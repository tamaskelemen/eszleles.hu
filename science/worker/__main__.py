"""The worker of the citizen science pipeline (README-tudomany.md): `python3 -m worker`.

It takes the jobs of science.jobs one by one (new uploads first), keeps its heartbeat in science.workers and logs
to stdout (docker logs) and, for what matters to the admin, to science.log. On SIGTERM (docker stop, deploy) it kills
the running search and puts that job back in the queue.
"""

import logging
import os
import signal
import sys
import time
import traceback

import psycopg2

from . import config
from .db import Db, Job
from .platesolve import Interrupted, solve, solver_version

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s", stream=sys.stdout)
log = logging.getLogger("science")

stopping = False


def on_signal(signum, frame):
    global stopping
    stopping = True
    log.info("signal %s, stopping", signum)


def image_file(path: str) -> str:
    # images.path is "/uploads/<file>", the uploads directory is mounted on its own
    relative = path.lstrip("/")
    if relative.startswith("uploads/"):
        relative = relative[len("uploads/"):]
    return os.path.join(config.UPLOADS_DIR, relative)


class Runner:
    def __init__(self, db: Db):
        self.db = db
        self.solver_version = solver_version()
        self.last_beat = 0.0

    def beat(self, state="busy", job_id=None, force=False):
        if force or time.monotonic() - self.last_beat >= config.HEARTBEAT:
            self.db.heartbeat(state, job_id)
            self.last_beat = time.monotonic()

    def run(self):
        recovered = self.db.recover()
        self.db.heartbeat("idle", started=True)
        self.db.log("info", f"started, version {config.VERSION}, solver {self.solver_version}, host {config.HOST}"
                    + (f", {recovered} interrupted job(s) put back" if recovered else ""))
        log.info("started, version %s, solver %s", config.VERSION, self.solver_version)

        while not stopping:
            self.beat("idle", force=True)
            job = self.db.claim()

            if job is None:
                self.db.wait(config.HEARTBEAT)
                continue

            self.process(job)

        self.db.heartbeat("stopped")
        self.db.log("info", "stopped")

    def process(self, job: Job):
        log.info("job %s: %s of image %s (attempt %s)", job.id, job.kind, job.image_id, job.attempts)
        self.beat("busy", job.id, force=True)
        started = time.monotonic()
        lines = []

        def duration():
            return int((time.monotonic() - started) * 1000)

        try:
            if job.kind == "plate_solve":
                result = self.plate_solve(job, lines)
            else:
                raise ValueError(f"unknown kind of job: {job.kind}")

            self.db.finish(job, result, self.text(lines), duration())
            log.info("job %s: %s in %.1fs", job.id, result, duration() / 1000)
        except Interrupted:
            self.db.requeue(job, self.text(lines))
            log.info("job %s: interrupted, back in the queue", job.id)
        except Exception as e:
            lines.append(traceback.format_exc())
            # the connection may be gone: then the job is put back by recover() after the reconnect
            retry = self.db.fail(job, f"{type(e).__name__}: {e}", self.text(lines), duration())
            log.warning("job %s failed%s: %s", job.id, ", tried again later" if retry else "", e)

    def plate_solve(self, job: Job, lines) -> str:
        image = self.db.image(job.image_id) if job.image_id else None

        if image is None:
            lines.append("the image is not in the database any more")
            return "skipped"
        if image.observation_deleted:
            lines.append(f"observation {image.observe_id} is deleted")
            return "skipped"

        hint = self.db.hint(image.observe_id)
        lines.append(f"observation {image.observe_id} ({image.type}), identified object: "
                     + (f"{hint.name} ({hint.ra:.4f} {hint.dec:+.4f})" if hint else "none"))

        started = time.monotonic()
        # solve() writes its output into `lines`, so it is kept also when it is interrupted or crashes
        outcome = solve(image_file(image.path), hint, lambda: self.beat("busy", job.id), lambda: stopping, lines)
        self.db.save_plate_solution(job, outcome, self.solver_version, int((time.monotonic() - started) * 1000))

        return outcome.status

    @staticmethod
    def text(lines) -> str:
        text = "\n".join(lines)
        if len(text) > config.LOG_LIMIT:
            half = config.LOG_LIMIT // 2
            text = text[:half] + "\n[…]\n" + text[-half:]
        return text


def main():
    signal.signal(signal.SIGTERM, on_signal)
    signal.signal(signal.SIGINT, on_signal)

    while not stopping:
        db = None
        try:
            db = Db()
            Runner(db).run()
        except psycopg2.Error as e:
            log.error("database: %s, reconnecting in 10s", e)
            for _ in range(10):
                if stopping:
                    break
                time.sleep(1)
        except Exception:
            log.error("crashed:\n%s", traceback.format_exc())
            try:
                if db is not None:
                    db.conn.rollback()
                    db.log("error", "crashed:\n" + traceback.format_exc())
            except Exception:
                pass
            time.sleep(10)
        finally:
            if db is not None:
                db.close()


if __name__ == "__main__":
    main()
