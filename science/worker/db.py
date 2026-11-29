"""The worker's access to the database: the queue, the heartbeat, the log and the results.

Two connections: `listen` (autocommit) only waits for the NOTIFY of new jobs; `conn` does everything else, each method
is one committed transaction.
"""

import json
import select
from dataclasses import dataclass
from typing import Optional

import psycopg2
import psycopg2.extras

from . import config
from .platesolve import Hint, Outcome, PIPELINE_VERSION

CHANNEL = "science_jobs"
# what only matters to the observations the app shows
VISIBLE_LINK_STATUSES = ("auto", "confirmed")


@dataclass
class Job:
    id: int
    kind: str
    image_id: Optional[int]
    attempts: int
    max_attempts: int
    reason: str


@dataclass
class ImageRow:
    id: int
    path: str
    observe_id: int
    observation_deleted: bool
    type: str


class Db:
    def __init__(self):
        self.conn = psycopg2.connect(config.DSN, application_name=f"science {config.NAME}")
        self.listen = psycopg2.connect(config.DSN, application_name=f"science {config.NAME} listen")
        self.listen.autocommit = True
        with self.listen.cursor() as cur:
            cur.execute(f"LISTEN {CHANNEL}")

    def close(self):
        for c in (self.conn, self.listen):
            try:
                c.close()
            except Exception:
                pass

    def _execute(self, sql, params=None, fetch=None):
        with self.conn:  # commits, or rolls back on an exception
            with self.conn.cursor(cursor_factory=psycopg2.extras.RealDictCursor) as cur:
                cur.execute(sql, params)
                if fetch == "one":
                    return cur.fetchone()
                if fetch == "all":
                    return cur.fetchall()
                return cur.rowcount

    # --- worker state

    def heartbeat(self, state: str, job_id: Optional[int] = None, started: bool = False):
        self._execute(
            """
            INSERT INTO science.workers (name, version, host, state, job_id, started_at, last_seen_at)
            VALUES (%(name)s, %(version)s, %(host)s, %(state)s, %(job_id)s, now(), now())
            ON CONFLICT (name) DO UPDATE SET version = EXCLUDED.version, host = EXCLUDED.host, state = EXCLUDED.state,
                job_id = EXCLUDED.job_id, last_seen_at = now()
                """ + (", started_at = now()" if started else ""),
            {"name": config.NAME, "version": config.VERSION, "host": config.HOST, "state": state, "job_id": job_id},
        )

    def log(self, level: str, message: str, job_id: Optional[int] = None):
        self._execute(
            "INSERT INTO science.log (worker, level, message, job_id) VALUES (%s, %s, %s, %s)",
            (config.NAME, level, message, job_id),
        )

    def wait(self, timeout: float) -> bool:
        """Waits for a NOTIFY at most timeout seconds. :return: whether one came"""
        if select.select([self.listen], [], [], timeout) == ([], [], []):
            return False
        self.listen.poll()
        came = bool(self.listen.notifies)
        self.listen.notifies.clear()
        return came

    # --- queue

    def recover(self) -> int:
        """Puts back the jobs this worker was doing when it was stopped, and the ones of the workers that vanished."""
        return self._execute(
            """
            UPDATE science.jobs SET status = 'queued', worker = NULL, started_at = NULL,
                attempts = GREATEST(attempts - 1, 0),
                log = coalesce(log || E'\n', '') || '--- interrupted, put back in the queue at ' || now()
            WHERE status = 'running' AND (worker = %s OR started_at < now() - make_interval(secs => %s))
            """,
            (config.NAME, config.STALE_AFTER),
        )

    def claim(self) -> Optional[Job]:
        row = self._execute(
            """
            UPDATE science.jobs SET status = 'running', worker = %s, started_at = now(), finished_at = NULL,
                attempts = attempts + 1
            WHERE id = (
                SELECT id FROM science.jobs
                WHERE status = 'queued' AND run_after <= now()
                ORDER BY priority, id
                FOR UPDATE SKIP LOCKED
                LIMIT 1
            )
            RETURNING id, kind, image_id, attempts, max_attempts, reason
            """,
            (config.NAME,),
            fetch="one",
        )
        return Job(**row) if row else None

    def finish(self, job: Job, result: str, log: str, duration_ms: int):
        self._execute(
            """
            UPDATE science.jobs SET status = 'done', result = %s, log = %s, error = NULL, finished_at = now(),
                duration_ms = %s
            WHERE id = %s
            """,
            (result, log, duration_ms, job.id),
        )

    def fail(self, job: Job, error: str, log: str, duration_ms: int) -> bool:
        """:return: whether it is tried again later"""
        retry = job.attempts < job.max_attempts
        self._execute(
            """
            UPDATE science.jobs SET status = %s, error = %s, log = %s, finished_at = now(), duration_ms = %s,
                worker = CASE WHEN %s THEN NULL ELSE worker END,
                run_after = now() + make_interval(mins => 5 * attempts)
            WHERE id = %s
            """,
            ("queued" if retry else "failed", error, log, duration_ms, retry, job.id),
        )
        return retry

    def requeue(self, job: Job, log: str):
        """the worker stops in the middle of the job, it does not count as an attempt"""
        self._execute(
            """
            UPDATE science.jobs SET status = 'queued', worker = NULL, started_at = NULL,
                attempts = GREATEST(attempts - 1, 0), log = %s
            WHERE id = %s
            """,
            (log + "\n--- interrupted, put back in the queue", job.id),
        )

    # --- plate solving

    def image(self, image_id: int) -> Optional[ImageRow]:
        row = self._execute(
            """
            SELECT i.id, i.path, i.observe_id, o.deleted_at IS NOT NULL AS observation_deleted, o.type
            FROM images i JOIN observations o ON o.id = i.observe_id
            WHERE i.id = %s
            """,
            (image_id,),
            fetch="one",
        )
        return ImageRow(**row) if row else None

    def hint(self, observation_id: int) -> Optional[Hint]:
        """the first identified object of the observation (confirmed ones first)"""
        row = self._execute(
            """
            SELECT s.id AS sky_object_id, s.name, s.ra, s.dec
            FROM observation_sky_objects l JOIN sky_objects s ON s.id = l.sky_object_id
            WHERE l.observation_id = %s AND l.status IN %s
            ORDER BY l.status = 'confirmed' DESC, l.id
            LIMIT 1
            """,
            (observation_id, VISIBLE_LINK_STATUSES),
            fetch="one",
        )
        return Hint(**row) if row else None

    def save_plate_solution(self, job: Job, outcome: Outcome, solver_version: str, duration_ms: int):
        values = {
            "ra": None, "dec": None, "field_width": None, "field_height": None, "radius": None, "pixel_scale": None,
            "orientation": None, "mirrored": None, "corners": None, "wcs": None, "index_name": None,
            "hint_in_field": None, "hint_offset": None,
            **outcome.values,
        }
        values["corners"] = json.dumps(values["corners"]) if values["corners"] is not None else None
        values.update({
            "image_id": job.image_id,
            "job_id": job.id,
            "status": outcome.status,
            "image_width": outcome.image_width,
            "image_height": outcome.image_height,
            "hint_sky_object_id": outcome.hint.sky_object_id if outcome.hint else None,
            "hint_used": outcome.hint_used,
            "pipeline_version": PIPELINE_VERSION,
            "solver_version": solver_version,
            "duration_ms": duration_ms,
        })
        columns = list(values)
        self._execute(
            f"""
            INSERT INTO science.plate_solutions ({", ".join(columns)}, solved_at)
            VALUES ({", ".join("%(" + c + ")s" for c in columns)}, now())
            ON CONFLICT (image_id) DO UPDATE SET
                {", ".join(f"{c} = EXCLUDED.{c}" for c in columns if c != "image_id")}, solved_at = now()
            """,
            values,
        )
