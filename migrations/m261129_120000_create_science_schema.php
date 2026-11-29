<?php

use app\components\science\Science;
use yii\db\Migration;

/**
 * The citizen science pipeline (README-tudomany.md): the `science` schema in the same database, written by the Python
 * worker (`science/`) and read by the admin area (`/admin/tudomany`).
 *
 * - `jobs`: the queue. A new row wakes the worker up via NOTIFY (sent at commit, so a rolled back upload never wakes
 *   it), the worker takes them with FOR UPDATE SKIP LOCKED.
 * - `plate_solutions`: one row per original image, the latest result of the plate solving (solved or failed).
 * - `workers`: heartbeat of the running workers.
 * - `log`: what the workers say outside the jobs (start, stop, crashes); a job's own output is in `jobs.log`.
 *
 * The Python side never changes the schema, only these migrations do. The `science_worker` role gets its rights here
 * if it exists already, otherwise later with `php yii science/grant`.
 */
class m261129_120000_create_science_schema extends Migration
{
    public function safeUp()
    {
        $this->execute('CREATE SCHEMA science');

        $this->execute(<<<SQL
CREATE TABLE science.jobs (
    id bigserial PRIMARY KEY,
    kind varchar(32) NOT NULL,
    image_id integer REFERENCES images(id) ON DELETE CASCADE ON UPDATE CASCADE,
    status varchar(16) NOT NULL DEFAULT 'queued',
    priority smallint NOT NULL DEFAULT 0,
    reason varchar(32) NOT NULL,
    requested_by integer REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    attempts smallint NOT NULL DEFAULT 0,
    max_attempts smallint NOT NULL DEFAULT 2,
    run_after timestamptz NOT NULL DEFAULT now(),
    worker varchar(64),
    created_at timestamptz NOT NULL DEFAULT now(),
    started_at timestamptz,
    finished_at timestamptz,
    duration_ms integer,
    result varchar(16),
    error text,
    log text,
    CONSTRAINT chk_jobs_status CHECK (status IN ('queued', 'running', 'done', 'failed', 'cancelled'))
)
SQL);
        $this->execute("CREATE INDEX idx_science_jobs_queue ON science.jobs (priority, id) WHERE status = 'queued'");
        $this->execute('CREATE INDEX idx_science_jobs_image_id ON science.jobs (image_id)');
        $this->execute('CREATE INDEX idx_science_jobs_status_finished_at ON science.jobs (status, finished_at)');

        $this->execute(<<<SQL
CREATE FUNCTION science.notify_job() RETURNS trigger AS $$
BEGIN
    PERFORM pg_notify('science_jobs', NEW.id::text);
    RETURN NEW;
END;
$$ LANGUAGE plpgsql
SQL);
        $this->execute(<<<SQL
CREATE TRIGGER trg_science_jobs_notify AFTER INSERT OR UPDATE OF status ON science.jobs
FOR EACH ROW WHEN (NEW.status = 'queued') EXECUTE FUNCTION science.notify_job()
SQL);

        $this->execute(<<<SQL
CREATE TABLE science.plate_solutions (
    image_id integer PRIMARY KEY REFERENCES images(id) ON DELETE CASCADE ON UPDATE CASCADE,
    job_id bigint REFERENCES science.jobs(id) ON DELETE SET NULL,
    status varchar(16) NOT NULL,
    ra double precision,
    dec double precision,
    field_width double precision,
    field_height double precision,
    radius double precision,
    pixel_scale double precision,
    orientation double precision,
    mirrored boolean,
    corners jsonb,
    wcs text,
    index_name varchar(64),
    image_width integer,
    image_height integer,
    hint_sky_object_id integer REFERENCES sky_objects(id) ON DELETE SET NULL ON UPDATE CASCADE,
    hint_used boolean NOT NULL DEFAULT false,
    hint_in_field boolean,
    hint_offset double precision,
    pipeline_version integer NOT NULL,
    solver_version varchar(32),
    duration_ms integer,
    solved_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT chk_plate_solutions_status CHECK (status IN ('solved', 'failed'))
)
SQL);
        $this->execute('CREATE INDEX idx_science_plate_solutions_status ON science.plate_solutions (status)');

        $this->execute(<<<SQL
CREATE TABLE science.workers (
    name varchar(64) PRIMARY KEY,
    version varchar(64),
    host varchar(255),
    state varchar(16) NOT NULL,
    job_id bigint,
    started_at timestamptz NOT NULL,
    last_seen_at timestamptz NOT NULL
)
SQL);

        $this->execute(<<<SQL
CREATE TABLE science.log (
    id bigserial PRIMARY KEY,
    created_at timestamptz NOT NULL DEFAULT now(),
    worker varchar(64),
    level varchar(16) NOT NULL,
    message text NOT NULL,
    job_id bigint
)
SQL);
        $this->execute('CREATE INDEX idx_science_log_created_at ON science.log (created_at)');

        Science::grant($this->db, function ($message) {
            echo "    > $message\n";
        });
    }

    public function safeDown()
    {
        $this->execute('DROP SCHEMA science CASCADE');
    }
}
