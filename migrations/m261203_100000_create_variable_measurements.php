<?php

use app\components\science\Science;
use yii\db\Migration;

/**
 * Műhely / Változócsillagok, phase 2 (README-valtozocsillagok.md): the photometry of the variable stars of a FITS file,
 * done by the worker's `fits_file` job before the file is deleted.
 *
 * - `science.fits_files`: the outcome of the photometry of the file: measured (linear) / estimated (rank-based) /
 *   failed / skipped, the band, the linearity test, FWHM, aperture, limiting magnitude, and the details (the fit, the
 *   comparison stars used) in `photometry`.
 * - `science.variable_stars`: the VSX stars met so far, by their VSX OID.
 * - `science.variable_measurements`: one per (file, star): the magnitude ± error or an upper limit, with its flags.
 */
class m261203_100000_create_variable_measurements extends Migration
{
    public function safeUp()
    {
        $this->execute(<<<SQL
ALTER TABLE science.fits_files
    ADD COLUMN phot_status varchar(16),
    ADD COLUMN phot_band varchar(4),
    ADD COLUMN linearity_slope double precision,
    ADD COLUMN linearity_slope_error double precision,
    ADD COLUMN linearity_scatter double precision,
    ADD COLUMN stretch_inverted boolean,
    ADD COLUMN fwhm double precision,
    ADD COLUMN aperture double precision,
    ADD COLUMN limiting_mag double precision,
    ADD COLUMN comparison_count integer,
    ADD COLUMN variable_count integer,
    ADD COLUMN photometry jsonb,
    ADD CONSTRAINT chk_fits_files_phot_status CHECK (phot_status IN ('measured', 'estimated', 'failed', 'skipped'))
SQL);

        $this->execute(<<<SQL
CREATE TABLE science.variable_stars (
    id serial PRIMARY KEY,
    vsx_oid integer NOT NULL UNIQUE,
    name varchar(64) NOT NULL,
    var_type varchar(48),
    ra double precision NOT NULL,
    dec double precision NOT NULL,
    max_mag double precision,
    max_band varchar(8),
    min_mag double precision,
    min_band varchar(8),
    min_is_amplitude boolean NOT NULL DEFAULT false,
    period double precision,
    epoch double precision,
    updated_at timestamptz NOT NULL DEFAULT now()
)
SQL);
        $this->execute('CREATE INDEX idx_science_variable_stars_name ON science.variable_stars (lower(name))');

        $this->execute(<<<SQL
CREATE TABLE science.variable_measurements (
    id bigserial PRIMARY KEY,
    fits_file_id bigint NOT NULL REFERENCES science.fits_files(id) ON DELETE CASCADE,
    variable_star_id integer NOT NULL REFERENCES science.variable_stars(id) ON DELETE CASCADE,
    jd double precision,
    magnitude double precision,
    error double precision,
    band varchar(4) NOT NULL,
    upper_limit boolean NOT NULL DEFAULT false,
    method varchar(16) NOT NULL,
    snr double precision,
    x double precision,
    y double precision,
    comparison_count integer,
    flags jsonb NOT NULL DEFAULT '[]',
    pipeline_version integer,
    created_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT uq_variable_measurements_file_star UNIQUE (fits_file_id, variable_star_id),
    CONSTRAINT chk_variable_measurements_method CHECK (method IN ('measured', 'estimated'))
)
SQL);
        $this->execute('CREATE INDEX idx_science_variable_measurements_star ON science.variable_measurements (variable_star_id, jd)');

        Science::grant($this->db, function ($message) {
            echo "    > $message\n";
        });
    }

    public function safeDown()
    {
        $this->execute('DROP TABLE science.variable_measurements');
        $this->execute('DROP TABLE science.variable_stars');
        $this->execute(<<<SQL
ALTER TABLE science.fits_files
    DROP CONSTRAINT chk_fits_files_phot_status,
    DROP COLUMN phot_status,
    DROP COLUMN phot_band,
    DROP COLUMN linearity_slope,
    DROP COLUMN linearity_slope_error,
    DROP COLUMN linearity_scatter,
    DROP COLUMN stretch_inverted,
    DROP COLUMN fwhm,
    DROP COLUMN aperture,
    DROP COLUMN limiting_mag,
    DROP COLUMN comparison_count,
    DROP COLUMN variable_count,
    DROP COLUMN photometry
SQL);
    }
}
