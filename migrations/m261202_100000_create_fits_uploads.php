<?php

use app\components\science\Science;
use yii\db\Migration;

/**
 * Műhely / Változócsillagok, phase 1 (README-valtozocsillagok.md): FITS uploads processed by the worker.
 *
 * - `science.fits_uploads`: one per upload of an admin (several files), with the optional target (a plate solving
 *   hint) and note.
 * - `science.fits_files`: one per uploaded file: its progress, the kept header values (never the site, the observer
 *   or serial numbers), the plate solving and the paths of the preview. The FITS itself is deleted after processing
 *   (`fits_deleted_at`); its path is relative to the FITS directory (`params['scienceFitsDir']`, /fits in the worker).
 * - `science.jobs.fits_file_id`: the file a job is about (kind `fits_file`), at most one waiting or running per file.
 */
class m261202_100000_create_fits_uploads extends Migration
{
    public function safeUp()
    {
        $this->execute(<<<SQL
CREATE TABLE science.fits_uploads (
    id bigserial PRIMARY KEY,
    user_id integer REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    note text,
    target varchar(64),
    target_ra double precision,
    target_dec double precision,
    target_sky_object_id integer REFERENCES sky_objects(id) ON DELETE SET NULL ON UPDATE CASCADE,
    created_at timestamptz NOT NULL DEFAULT now()
)
SQL);
        $this->execute('CREATE INDEX idx_science_fits_uploads_created_at ON science.fits_uploads (created_at)');

        $this->execute(<<<SQL
CREATE TABLE science.fits_files (
    id bigserial PRIMARY KEY,
    upload_id bigint NOT NULL REFERENCES science.fits_uploads(id) ON DELETE CASCADE,
    original_name varchar(255) NOT NULL,
    size_bytes bigint NOT NULL,
    received_bytes bigint NOT NULL DEFAULT 0,
    path varchar(255),
    status varchar(16) NOT NULL DEFAULT 'uploading',
    stage varchar(32),
    message text,
    header jsonb,
    date_obs timestamptz,
    mid_time timestamptz,
    mid_time_exact boolean,
    exposure double precision,
    stack_count integer,
    instrument varchar(128),
    telescope varchar(128),
    filter varchar(32),
    bayer_pattern varchar(8),
    data_kind varchar(16),
    width integer,
    height integer,
    binning smallint,
    header_scale double precision,
    header_ra double precision,
    header_dec double precision,
    solve_status varchar(16),
    solve_hint varchar(32),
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
    preview_path varchar(255),
    thumbnail_path varchar(255),
    fits_deleted_at timestamptz,
    pipeline_version integer,
    duration_ms integer,
    processed_at timestamptz,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT chk_fits_files_status CHECK (status IN ('uploading', 'queued', 'processing', 'done', 'failed')),
    CONSTRAINT chk_fits_files_solve_status CHECK (solve_status IN ('solved', 'failed'))
)
SQL);
        $this->execute('CREATE INDEX idx_science_fits_files_upload_id ON science.fits_files (upload_id)');
        $this->execute('CREATE INDEX idx_science_fits_files_status ON science.fits_files (status)');

        $this->execute('ALTER TABLE science.jobs ADD COLUMN fits_file_id bigint REFERENCES science.fits_files(id) ON DELETE CASCADE');
        $this->execute(<<<SQL
CREATE UNIQUE INDEX idx_science_jobs_pending_fits ON science.jobs (kind, fits_file_id)
WHERE status IN ('queued', 'running') AND fits_file_id IS NOT NULL
SQL);
        $this->execute('CREATE INDEX idx_science_jobs_fits_file_id ON science.jobs (fits_file_id)');

        // the new tables get the worker's rights by the default privileges; this is for a role made since
        Science::grant($this->db, function ($message) {
            echo "    > $message\n";
        });
    }

    public function safeDown()
    {
        $this->execute('DROP INDEX science.idx_science_jobs_fits_file_id');
        $this->execute('DROP INDEX science.idx_science_jobs_pending_fits');
        $this->execute('ALTER TABLE science.jobs DROP COLUMN fits_file_id');
        $this->execute('DROP TABLE science.fits_files');
        $this->execute('DROP TABLE science.fits_uploads');
    }
}
