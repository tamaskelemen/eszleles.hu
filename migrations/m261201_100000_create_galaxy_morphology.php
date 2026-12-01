<?php

use app\components\science\Science;
use yii\db\Migration;

/**
 * Felfedezések, galaxy morphology, phase 1 (README-felfedezesek.md):
 *
 * - `sky_objects.position_angle`: of the major axis, east of north, from OpenNGC (`php yii sky/position-angles`).
 * - `science.jobs.sky_object_id`: the object a job is about (a galaxy measurement is per image and galaxy); at most
 *   one waiting or running job of the same kind, image and object.
 * - `science.analyses`: one row per (module, image, object), the latest result of a measuring step: status, quality
 *   score, flags and the layers of the image viewer.
 * - `science.measurements`: the measured numbers of an analysis, one row per key (long format, so a new measurement
 *   needs no new column and the comparison works the same for every module).
 * - `science.galaxy_targets(image_id)`: the catalogued galaxies a solved image may show big enough to measure. Used by
 *   the worker (after the plate solving) and by `php yii science/galaxies` (backfill), so the rule is in one place.
 */
class m261201_100000_create_galaxy_morphology extends Migration
{
    public function safeUp()
    {
        $this->addColumn('sky_objects', 'position_angle', $this->double());

        $this->execute('ALTER TABLE science.jobs ADD COLUMN sky_object_id integer REFERENCES sky_objects(id) ON DELETE CASCADE ON UPDATE CASCADE');
        $this->execute(<<<SQL
CREATE UNIQUE INDEX idx_science_jobs_pending ON science.jobs (kind, image_id, coalesce(sky_object_id, 0))
WHERE status IN ('queued', 'running')
SQL);

        $this->execute(<<<SQL
CREATE TABLE science.analyses (
    id bigserial PRIMARY KEY,
    module varchar(32) NOT NULL,
    image_id integer NOT NULL REFERENCES images(id) ON DELETE CASCADE ON UPDATE CASCADE,
    sky_object_id integer NOT NULL REFERENCES sky_objects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    job_id bigint REFERENCES science.jobs(id) ON DELETE SET NULL,
    status varchar(16) NOT NULL,
    message text,
    flags jsonb NOT NULL DEFAULT '[]',
    quality_score double precision,
    region jsonb,
    overlays jsonb,
    pipeline_version integer NOT NULL,
    duration_ms integer,
    analysed_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT chk_analyses_status CHECK (status IN ('measured', 'failed')),
    CONSTRAINT uq_analyses UNIQUE (module, image_id, sky_object_id)
)
SQL);
        $this->execute('CREATE INDEX idx_science_analyses_object ON science.analyses (module, sky_object_id)');
        $this->execute('CREATE INDEX idx_science_analyses_image ON science.analyses (image_id)');

        $this->execute(<<<SQL
CREATE TABLE science.measurements (
    analysis_id bigint NOT NULL REFERENCES science.analyses(id) ON DELETE CASCADE,
    key varchar(48) NOT NULL,
    value double precision,
    error double precision,
    PRIMARY KEY (analysis_id, key)
)
SQL);
        $this->execute('CREATE INDEX idx_science_measurements_key ON science.measurements (key)');

        // galaxies (type G) with a catalogued size whose center is within the radius of the field and whose major
        // axis is at least 40 pixels; the worker checks the exact frame. The biggest 20 of a very wide field.
        $this->execute(<<<SQL
CREATE FUNCTION science.galaxy_targets(p_image_id integer) RETURNS TABLE (sky_object_id integer) AS $$
    SELECT s.id
    FROM science.plate_solutions ps
    JOIN sky_objects s ON s.type = 'G' AND s.size IS NOT NULL
        AND s.size * 60 / ps.pixel_scale >= 40
        AND s.dec BETWEEN ps.dec - ps.radius AND ps.dec + ps.radius
    WHERE ps.image_id = p_image_id AND ps.status = 'solved'
        AND degrees(acos(least(1, sin(radians(s.dec)) * sin(radians(ps.dec))
            + cos(radians(s.dec)) * cos(radians(ps.dec)) * cos(radians(s.ra - ps.ra))))) <= ps.radius
    ORDER BY s.size DESC
    LIMIT 20
$$ LANGUAGE sql STABLE
SQL);

        Science::grant($this->db, function ($message) {
            echo "    > $message\n";
        });
    }

    public function safeDown()
    {
        $this->execute('DROP FUNCTION science.galaxy_targets(integer)');
        $this->execute('DROP TABLE science.measurements');
        $this->execute('DROP TABLE science.analyses');
        $this->execute('DROP INDEX science.idx_science_jobs_pending');
        $this->execute('ALTER TABLE science.jobs DROP COLUMN sky_object_id');
        $this->dropColumn('sky_objects', 'position_angle');
    }
}
