# Tudomány – the citizen science pipeline

The uploaded images are processed for science. What is measured after the plate solving is in README-felfedezesek.md
(Felfedezések: galaxy morphology). **Phase 1: plate solving** of the deep sky images
(astrometry.net): where the image is on the sky, how big the field is, the pixel scale, the orientation, and whether
the identified object is really in it. Everything is for the admins only for now (`/admin/tudomany`). The next phases
(photometry, transients, text summaries) are decided after looking at these results.

## How it works

```
upload (PHP)                          science worker (Python, Docker)
  AbstractObserveForm::uploadImage()
  └ Science::onImageUploaded()  ──►  science.jobs  ──NOTIFY at commit──►  claims a job (FOR UPDATE SKIP LOCKED)
                                                                           solve-field around the identified object,
                                                                           then blind
  /admin/tudomany  ◄── reads ──  science.plate_solutions, jobs, workers, log  ◄── writes
```

- **Same database, own schema.** Everything is in the `science` schema of the app's database (migration
  `m261129_120000_create_science_schema`). The queue is a table: the job is inserted in the upload's transaction, so it
  exists only if the upload is saved, and the NOTIFY of its trigger wakes the worker at commit. The Yii migrations
  own the schema; the worker never changes it.
- **Its own database role.** The worker connects as `science_worker`: it can only read `images`, `observations`,
  `observation_sky_objects`, `sky_objects` (`Science::READ_TABLES`) and write in `science.*` (`Science::grant()`).
- **Jobs** (`science.jobs`, `models/science/Job`): `queued → running → done / failed` (or `cancelled` by an admin).
  New uploads and the admin's manual reruns have priority 0, the old images (backfill) 10, so a new upload is next
  even while the backfill runs. An exception is tried again later (`max_attempts` = 2, 5 minutes apart); an image that
  can not be solved is not an error: the job is `done` with result `failed`. A job whose observation is deleted is
  `done` with result `skipped`. The output of the job (the full solve-field output) is in `jobs.log`.
- **Restarts.** On SIGTERM (`docker stop`, deploy) the worker kills the running search and puts that job back
  without counting the attempt. After a crash the job is put back when the worker starts again (same
  `SCIENCE_WORKER_NAME`), or by any worker after 15 minutes.
- **Heartbeat** (`science.workers`): every 30 s, also while it is busy. Not seen for 90 s = "Nem válaszol" on the admin.
- **Log**: the worker's own messages (start, stop, crashes) in `science.log`; everything also goes to stdout
  (`docker compose -f science/docker-compose.yml logs -f`, rotated by Docker at 5 × 10 MB).

### The plate solving (`science/worker/platesolve.py`)

1. The original image (JPEG/PNG/GIF) becomes a grayscale FITS, flipped so that the FITS rows count from the bottom.
2. `solve-field` with `--downsample` so that the longer side is ≤ 2000 px, field widths 0.1°–30°:
   first within 10° of the identified object (`observation_sky_objects`, a confirmed one first, 60 s CPU), then
   blind (180 s CPU). So a wrong identification is still solved, and flagged.
3. Measured on the original pixels: center, field width/height, radius (to the corners), ″/px, the direction of the
   top of the image (east of north), mirrored or not, the four corners, the full WCS header, the index file that
   solved it, and whether the identified object is in the field and how far from the center
   (`hint_in_field`, `hint_offset`). "Objektum nincs a képen" on the admin lists the likely wrong identifications.

`PIPELINE_VERSION` is stored with every result: bump it when the results would be different, and the old ones can be
found and redone.

### The admin area (`/admin/tudomany`, `ScienceController`, `views/science/`)

- **Áttekintés**: the workers (state, version, current job), the queue (by reason, an estimate of the time to the
  end), how far the deep sky images are, the latest uploads and finished jobs, the latest log; buttons "Hiányzók
  sorba" (backfill) and "Sikertelenek újra". `?frissites=1` reloads it every 15 s.
- **Feladatok**: every job, filtered by status and reason; a job's page has its full output, "Törlés a sorból"
  (queued only) and rerun.
- **Eredmények**: the plate solutions, filtered by result and by the identified object (in / not in the field / none).
- **Kép** (`/admin/tudomany/kep/<image id>`): the image next to its field drawn on DSS2 (Aladin Lite, the top edge is
  green), every number, the WCS header, the image's jobs, rerun. The observation page has a "Plate solving" button to
  it for admins.
- **Napló**: `science.log`.

## Running it locally

```bash
science/download-index.sh science/index 4107 4108 4109 4110 4111 4112 4113 4114 4115 4116 4117 4118 4119 5206
docker compose exec db psql -U keltom -d eszleles -c "CREATE ROLE science_worker LOGIN PASSWORD 'science'"
docker compose exec php php yii migrate          # also grants the rights (or: php yii science/grant)
docker compose up -d --build science
docker compose exec php php yii science/enqueue  # the images that have no result yet
docker compose logs -f science
```

The local set of index files (~0.7 GB) solves fields wider than ~20′; add `5205 5204 5203` for smaller ones.

## Setting it up on the server (once)

The worker is the only Docker container on the server for now; the site, Apache, PHP and Postgres stay on the
host. It uses `network_mode: host`, so it reaches the host's Postgres on `localhost:5432` (the usual
`host … 127.0.0.1/32 scram-sha-256` line of `pg_hba.conf` is enough, nothing to open), and it gets at most 2 of the 4
CPUs and 3 GB of memory, so the site stays fast during the backfill.

1. **Index files** (~9.5 GB: fields from ~10′ to ~19°; the server has room for `5201` too, ~10 GB more, for ~5′
   fields). It takes a while, run it in `tmux`/`screen`; it can be run again, it continues:
   ```bash
   sudo mkdir -p /srv/astrometry-index && sudo chown keltom: /srv/astrometry-index
   /var/www/html/eszleleshu/science/download-index.sh /srv/astrometry-index
   ```
2. **Database role**, with a generated password:
   ```bash
   sudo -u postgres psql -c "CREATE ROLE science_worker LOGIN PASSWORD '<password>'"
   ```
3. **Deploy the code and migrate** (the migration grants the rights since the role exists; otherwise
   `php yii science/grant`):
   ```bash
   cd /var/www/html/eszleleshu && git pull && php yii migrate
   ```
4. **Settings**: `cp science/.env.example science/.env && chmod 600 science/.env`, then set the password and the
   database name (`dbname` of `config/db.php`) in `SCIENCE_DB_DSN`, and check the two directories.
5. **Start it**: `science/deploy.sh` (the user needs to be in the `docker` group, or use `sudo`). `/admin/tudomany`
   shows the worker as "Vár" within a few seconds.
6. **The old images**: "Hiányzók sorba" on `/admin/tudomany` (or `php yii science/enqueue`). ~2300 images take from
   several hours to a few days, depending on how many need the blind search; the overview shows an estimate. New
   uploads go before them.

The uploads must be readable by others (the container runs as uid 10001, read-only mount); the usual 644 of the
files uploaded by Apache is fine.

## Later deploys

```bash
git pull && php yii migrate && science/deploy.sh
```

`deploy.sh` rebuilds the image (cached, quick if nothing changed under `science/`) and restarts the worker with the
current commit as its version; the running search is put back in the queue and restarted. Switching off the queueing
of new uploads: `'science' => false` in `features` of `config/params.php` (`Features::SCIENCE`); the admin area keeps
working, `php yii science/enqueue` queues what was missed.

When the whole site moves to Docker, the worker only needs its `SCIENCE_DB_DSN` host and its uploads volume changed.

## Adding a kind of job

The jobs are steps of a chain (`science/worker/steps.py`): a `Step` subclass in `STEPS` with its `kind`, and if it
follows another step, `after`, `needs` (the results it follows) and `targets()` (one job per object of the image, or
one for the whole image); the follow-ups are queued in the transaction that finishes the job. Plus a `Job::KIND_*`
constant with its label, its result table in a migration (the default privileges give the worker the rights), or
the generic `science.analyses`/`measurements` of the research topics (README-felfedezesek.md), and its pages.
Galaxy morphology (README-felfedezesek.md) follows the plate solving this way.
