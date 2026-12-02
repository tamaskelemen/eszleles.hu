"""Settings of the worker, from the environment (science/.env on the server, docker-compose.yml locally)."""

import os
import socket

# libpq connection string of the science_worker role, e.g. "host=localhost dbname=eszlelesdb user=science_worker password=..."
DSN = os.environ["SCIENCE_DB_DSN"]

# the name in science.workers and science.jobs.worker; keep it the same across restarts, so a restart finds its own
# interrupted job
NAME = os.environ.get("SCIENCE_WORKER_NAME", "worker-1")
# git commit of the running code, set by deploy.sh
VERSION = os.environ.get("SCIENCE_VERSION", "dev")
HOST = socket.gethostname()

# web/uploads of the app, mounted read-only; images.path is "/uploads/<file>"
UPLOADS_DIR = os.environ.get("SCIENCE_UPLOADS_DIR", "/uploads")
# the FITS uploads of Műhely / Változócsillagok (params['scienceFitsDir'] of the app), mounted read-write: the worker
# deletes the processed files and writes the previews (previews/)
FITS_DIR = os.environ.get("SCIENCE_FITS_DIR", "/fits")
# the astrometry.net index files, see download-index.sh
INDEX_DIR = os.environ.get("SCIENCE_INDEX_DIR", "/index")

# seconds between two heartbeats (as Worker::HEARTBEAT in PHP); also the longest wait for a NOTIFY
HEARTBEAT = 30

# a running job whose worker has not been seen for this long is put back in the queue
STALE_AFTER = 15 * 60

# plate solving: CPU seconds of a search around the identified object, and of a blind search
CPU_LIMIT_HINTED = int(os.environ.get("SCIENCE_CPU_LIMIT_HINTED", "60"))
CPU_LIMIT_BLIND = int(os.environ.get("SCIENCE_CPU_LIMIT_BLIND", "180"))
# degrees around the identified object where the center of the image is looked for
HINT_RADIUS = 10
# widths of the field that are tried, in degrees
SCALE_LOW = 0.1
SCALE_HIGH = 30
# the image is shrunk until its longer side is at most this many pixels before the stars are looked for
SOLVE_MAX_SIZE = 2000

# the output of a job that is kept in science.jobs.log
LOG_LIMIT = 30000
