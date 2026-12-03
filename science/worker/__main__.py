"""The worker of the citizen science pipeline (README-tudomany.md): `python3 -m worker`.

It takes the jobs of science.jobs one by one (new uploads first), keeps its heartbeat in science.workers and logs
to stdout (docker logs) and, for what matters to the admin, to science.log. On SIGTERM (docker stop, deploy) it kills
the running search and puts that job back in the queue. A thread of its own collects the ZTF g light curves of the
variable stars (ztf.py).
"""

import logging
import os
import signal
import sys
import threading
import time
import traceback

import psycopg2

from . import config
from .db import Db, Job
from .platesolve import Interrupted, Postponed, solver_version
from .steps import STEPS, Context, PlateSolve, follow_ups
from .ztf import Collector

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
        PlateSolve.solver_version = self.solver_version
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
        subject = f"FITS file {job.fits_file_id}" if job.fits_file_id else f"image {job.image_id}"
        log.info("job %s: %s of %s%s (attempt %s)", job.id, job.kind, subject,
                 f", object {job.sky_object_id}" if job.sky_object_id else "", job.attempts)
        self.beat("busy", job.id, force=True)
        started = time.monotonic()
        lines = []

        def duration():
            return int((time.monotonic() - started) * 1000)

        try:
            step = STEPS.get(job.kind)
            if step is None:
                raise ValueError(f"unknown kind of job: {job.kind}")

            context = Context(db=self.db, beat=lambda: self.beat("busy", job.id), stopping=lambda: stopping,
                              image_file=image_file, lines=lines)
            result = step.run(context, job)
            jobs = follow_ups(self.db, job, result)
            if jobs:
                lines.append("queued: " + ", ".join(f"{kind}{f' (object {o})' if o else ''}" for kind, o in jobs))

            self.db.finish(job, result, self.text(lines), duration(), jobs)
            log.info("job %s: %s in %.1fs", job.id, result, duration() / 1000)
        except Interrupted:
            self.db.requeue(job, self.text(lines))
            log.info("job %s: interrupted, back in the queue", job.id)
        except Postponed as e:
            lines.append(f"postponed: {e}")
            self.db.postpone(job, self.text(lines), e.minutes)
            log.info("job %s: postponed by %s minutes (%s)", job.id, e.minutes, e)
        except Exception as e:
            lines.append(traceback.format_exc())
            # the connection may be gone: then the job is put back by recover() after the reconnect
            retry = self.db.fail(job, f"{type(e).__name__}: {e}", self.text(lines), duration())
            log.warning("job %s failed%s: %s", job.id, ", tried again later" if retry else "", e)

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

    # daemon: a request to IRSA in flight does not hold up a stop, its star stays marked
    threading.Thread(target=Collector(lambda: stopping).run, name="ztf", daemon=True).start()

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
