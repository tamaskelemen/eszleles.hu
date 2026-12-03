"""The worker's access to the database: the queue, the heartbeat, the log and the results.

Two connections: `listen` (autocommit) only waits for the NOTIFY of new jobs; `conn` does everything else, each method
is one committed transaction.
"""

import json
import math
import select
from dataclasses import dataclass
from typing import List, Optional

import psycopg2
import psycopg2.extras

from . import config, ztf
from .galaxy import Galaxy, Result
from .platesolve import Hint, Outcome, PIPELINE_VERSION

CHANNEL = "science_jobs"
# what only matters to the observations the app shows
VISIBLE_LINK_STATUSES = ("auto", "confirmed")


@dataclass
class Job:
    id: int
    kind: str
    image_id: Optional[int]
    sky_object_id: Optional[int]
    priority: int
    attempts: int
    max_attempts: int
    reason: str
    fits_file_id: Optional[int] = None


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
            RETURNING id, kind, image_id, sky_object_id, priority, attempts, max_attempts, reason, fits_file_id
            """,
            (config.NAME,),
            fetch="one",
        )
        return Job(**row) if row else None

    def finish(self, job: Job, result: str, log: str, duration_ms: int, follow_ups=()):
        """
        :param follow_ups: (kind, sky_object_id) of the jobs of the same image to queue in the same transaction, with
            the priority and reason of this one; one that is waiting or running already is left out
        """
        with self.conn:
            with self.conn.cursor() as cur:
                cur.execute(
                    """
                    UPDATE science.jobs SET status = 'done', result = %s, log = %s, error = NULL, finished_at = now(),
                        duration_ms = %s
                    WHERE id = %s
                    """,
                    (result, log, duration_ms, job.id),
                )
                for kind, sky_object_id in follow_ups:
                    cur.execute(
                        """
                        INSERT INTO science.jobs (kind, image_id, sky_object_id, reason, priority)
                        VALUES (%s, %s, %s, %s, %s)
                        ON CONFLICT DO NOTHING
                        """,
                        (kind, job.image_id, sky_object_id, job.reason, job.priority),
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

    def postpone(self, job: Job, log: str, minutes: int):
        """something the job needs is not available now: back in the queue for later, not counted as an attempt"""
        self._execute(
            """
            UPDATE science.jobs SET status = 'queued', worker = NULL, started_at = NULL,
                attempts = GREATEST(attempts - 1, 0), log = %s, run_after = now() + make_interval(mins => %s)
            WHERE id = %s
            """,
            (log + f"\n--- postponed by {minutes} minutes", minutes, job.id),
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

    # --- the measuring steps

    def plate_solution(self, image_id: int) -> Optional[dict]:
        """the solved plate solution of an image: wcs, image_width, image_height, pixel_scale, ra, dec, radius"""
        return self._execute(
            """
            SELECT wcs, image_width, image_height, pixel_scale, ra, dec, radius
            FROM science.plate_solutions WHERE image_id = %s AND status = 'solved'
            """,
            (image_id,),
            fetch="one",
        )

    def galaxy_targets(self, image_id: int) -> List[int]:
        rows = self._execute("SELECT sky_object_id FROM science.galaxy_targets(%s)", (image_id,), fetch="all")
        return [r["sky_object_id"] for r in rows]

    GALAXY_COLUMNS = "id AS sky_object_id, name, ra, dec, size, min_axis, position_angle"

    def galaxy(self, sky_object_id: int) -> Optional[Galaxy]:
        row = self._execute(f"SELECT {self.GALAXY_COLUMNS} FROM sky_objects WHERE id = %s", (sky_object_id,), fetch="one")
        return Galaxy(**row) if row else None

    def galaxies_near(self, ra: float, dec: float, radius: float, except_id: int) -> List[Galaxy]:
        """the catalogued galaxies within radius degrees"""
        rows = self._execute(
            f"""
            SELECT {self.GALAXY_COLUMNS} FROM sky_objects
            WHERE type = 'G' AND id <> %(id)s AND dec BETWEEN %(dec)s - %(r)s AND %(dec)s + %(r)s
                AND degrees(acos(least(1, sin(radians(dec)) * sin(radians(%(dec)s))
                    + cos(radians(dec)) * cos(radians(%(dec)s)) * cos(radians(ra - %(ra)s))))) <= %(r)s
            """,
            {"id": except_id, "ra": ra, "dec": dec, "r": radius},
            fetch="all",
        )
        return [Galaxy(**r) for r in rows]

    def save_analysis(self, module: str, job: Job, result: Result, version: int, duration_ms: int):
        """the latest result of a measuring step of an image and object, with its measurements"""
        with self.conn:
            with self.conn.cursor() as cur:
                cur.execute(
                    """
                    INSERT INTO science.analyses (module, image_id, sky_object_id, job_id, status, message, flags,
                        quality_score, region, overlays, pipeline_version, duration_ms, analysed_at)
                    VALUES (%(module)s, %(image_id)s, %(sky_object_id)s, %(job_id)s, %(status)s, %(message)s,
                        %(flags)s, %(quality_score)s, %(region)s, %(overlays)s, %(version)s, %(duration_ms)s, now())
                    ON CONFLICT (module, image_id, sky_object_id) DO UPDATE SET job_id = EXCLUDED.job_id,
                        status = EXCLUDED.status, message = EXCLUDED.message, flags = EXCLUDED.flags,
                        quality_score = EXCLUDED.quality_score, region = EXCLUDED.region,
                        overlays = EXCLUDED.overlays, pipeline_version = EXCLUDED.pipeline_version,
                        duration_ms = EXCLUDED.duration_ms, analysed_at = now()
                    RETURNING id
                    """,
                    {
                        "module": module, "image_id": job.image_id, "sky_object_id": job.sky_object_id,
                        "job_id": job.id, "status": result.status, "message": result.message or None,
                        "flags": json.dumps(result.flags), "quality_score": result.quality_score,
                        "region": json.dumps(result.region) if result.region else None,
                        "overlays": json.dumps(result.overlays) if result.overlays else None,
                        "version": version, "duration_ms": duration_ms,
                    },
                )
                analysis_id = cur.fetchone()[0]
                cur.execute("DELETE FROM science.measurements WHERE analysis_id = %s", (analysis_id,))
                rows = [(analysis_id, key, clean(value), clean(error))
                        for key, (value, error) in result.values.items() if clean(value) is not None]
                if rows:
                    psycopg2.extras.execute_values(
                        cur, "INSERT INTO science.measurements (analysis_id, key, value, error) VALUES %s", rows)

    def delete_analysis(self, module: str, image_id: int, sky_object_id: int):
        self._execute(
            "DELETE FROM science.analyses WHERE module = %s AND image_id = %s AND sky_object_id = %s",
            (module, image_id, sky_object_id),
        )


    # --- FITS uploads (Műhely / Változócsillagok)

    def fits_file(self, file_id: int) -> Optional[dict]:
        return self._execute(
            """
            SELECT f.id, f.upload_id, f.original_name, f.size_bytes, f.path, f.created_at, u.target, u.target_ra,
                u.target_dec
            FROM science.fits_files f JOIN science.fits_uploads u ON u.id = f.upload_id
            WHERE f.id = %s
            """,
            (file_id,),
            fetch="one",
        )

    # the columns the worker writes; anything else is a programming error
    FITS_FILE_COLUMNS = {
        "status", "stage", "message", "header", "date_obs", "mid_time", "mid_time_exact", "exposure", "stack_count",
        "instrument", "telescope", "filter", "bayer_pattern", "data_kind", "width", "height", "binning",
        "header_scale", "header_ra", "header_dec", "solve_status", "solve_hint", "ra", "dec", "field_width",
        "field_height", "radius", "pixel_scale", "orientation", "mirrored", "corners", "wcs", "index_name",
        "preview_path", "thumbnail_path", "path", "fits_deleted_at", "pipeline_version", "duration_ms", "processed_at",
    }

    def update_fits_file(self, file_id: int, values: dict):
        unknown = set(values) - self.FITS_FILE_COLUMNS
        if unknown:
            raise ValueError(f"unknown columns of science.fits_files: {unknown}")
        if not values:
            return
        self._execute(
            f"UPDATE science.fits_files SET {', '.join(f'{c} = %({c})s' for c in values)} WHERE id = %(id)s",
            {**values, "id": file_id},
        )

    def save_photometry(self, file_id: int, result, mid_time, version: int):
        """the photometry of a file (photometry.Result): its summary on the file, the VSX stars (upserted) and one
        measurement per star, replacing what was there"""
        jd = mid_time.timestamp() / 86400 + 2440587.5 if mid_time is not None else None
        with self.conn:
            with self.conn.cursor() as cur:
                cur.execute(
                    """
                    UPDATE science.fits_files SET phot_status = %s, phot_band = %s, linearity_slope = %s,
                        linearity_slope_error = %s, linearity_scatter = %s, stretch_inverted = %s, fwhm = %s,
                        aperture = %s, limiting_mag = %s, comparison_count = %s, variable_count = %s, photometry = %s
                    WHERE id = %s
                    """,
                    (result.status, result.band, clean(result.slope), clean(result.slope_error),
                     clean(result.scatter), result.stretch_inverted, clean(result.fwhm), clean(result.aperture),
                     clean(result.limiting_mag), result.comparison_count, len(result.measurements),
                     json.dumps(result.details, default=float) if result.details else None, file_id),
                )
                cur.execute("DELETE FROM science.variable_measurements WHERE fits_file_id = %s", (file_id,))
                for m in result.measurements:
                    s = m.star
                    cur.execute(
                        """
                        INSERT INTO science.variable_stars (vsx_oid, name, var_type, ra, dec, max_mag, max_band,
                            min_mag, min_band, min_is_amplitude, period, epoch)
                        VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
                        ON CONFLICT (vsx_oid) DO UPDATE SET name = EXCLUDED.name, var_type = EXCLUDED.var_type,
                            ra = EXCLUDED.ra, dec = EXCLUDED.dec, max_mag = EXCLUDED.max_mag,
                            max_band = EXCLUDED.max_band, min_mag = EXCLUDED.min_mag, min_band = EXCLUDED.min_band,
                            min_is_amplitude = EXCLUDED.min_is_amplitude, period = EXCLUDED.period,
                            epoch = EXCLUDED.epoch, updated_at = now()
                        RETURNING id
                        """,
                        (s.oid, s.name, s.type, s.ra, s.dec, clean(s.max_mag), s.max_band, clean(s.min_mag),
                         s.min_band, s.min_is_amplitude, clean(s.period), clean(s.epoch)),
                    )
                    star_id = cur.fetchone()[0]
                    cur.execute(
                        """
                        INSERT INTO science.variable_measurements (fits_file_id, variable_star_id, jd, magnitude,
                            error, band, upper_limit, method, snr, x, y, comparison_count, flags, pipeline_version)
                        VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
                        """,
                        (file_id, star_id, jd, clean(m.magnitude), clean(m.error), result.band, m.upper_limit,
                         result.status, clean(m.snr), float(m.x), float(m.y), result.comparison_count,
                         json.dumps(m.flags), version),
                    )
                    if m.magnitude is not None and not m.upper_limit:
                        # a star with a new value gets its ZTF g light curve (ztf.py), at most once a month
                        cur.execute(
                            """
                            UPDATE science.variable_stars SET ztf_wanted_at = now(), ztf_attempts = 0,
                                ztf_retry_after = NULL
                            WHERE id = %s AND ztf_wanted_at IS NULL AND (ztf_fetched_at IS NULL
                                OR ztf_fetched_at < now() - make_interval(days => %s))
                            """,
                            (star_id, ztf.REFRESH_DAYS),
                        )

    def set_upload_target(self, upload_id: int, ra: float, dec: float):
        self._execute("UPDATE science.fits_uploads SET target_ra = %s, target_dec = %s WHERE id = %s",
                      (ra, dec, upload_id))


def clean(value) -> Optional[float]:
    """a finite float or None"""
    if value is None:
        return None
    value = float(value)
    return value if math.isfinite(value) else None
