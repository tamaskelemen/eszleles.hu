<?php

use app\components\science\Science;
use yii\db\Migration;

/**
 * Műhely / Változócsillagok (README-valtozocsillagok.md): the ZTF g light curve of a star, collected by the worker
 * (science/worker/ztf.py) when the star gets a new measurement, shown with ours on the star page.
 *
 * - `science.ztf_observations`: the good (catflags 0) ZTF g points of a star; a new fetch replaces them all.
 * - `science.variable_stars.ztf_*`: `ztf_wanted_at` the star waits for a fetch (set by a new measurement or
 *   `php yii science/ztf`), `ztf_fetched_at` / `ztf_count` the last fetch, `ztf_attempts` / `ztf_retry_after` /
 *   `ztf_error` its failures.
 */
class m261203_150000_create_ztf_observations extends Migration
{
    public function safeUp()
    {
        $this->execute(<<<SQL
CREATE TABLE science.ztf_observations (
    id bigserial PRIMARY KEY,
    variable_star_id integer NOT NULL REFERENCES science.variable_stars(id) ON DELETE CASCADE,
    jd double precision NOT NULL,
    magnitude double precision NOT NULL,
    uncertainty double precision,
    ztf_oid bigint NOT NULL
)
SQL);
        $this->execute('CREATE INDEX idx_science_ztf_observations_star ON science.ztf_observations (variable_star_id, jd)');

        $this->execute(<<<SQL
ALTER TABLE science.variable_stars
    ADD COLUMN ztf_wanted_at timestamptz,
    ADD COLUMN ztf_fetched_at timestamptz,
    ADD COLUMN ztf_count integer,
    ADD COLUMN ztf_attempts smallint NOT NULL DEFAULT 0,
    ADD COLUMN ztf_retry_after timestamptz,
    ADD COLUMN ztf_error text
SQL);
        $this->execute('CREATE INDEX idx_science_variable_stars_ztf_wanted ON science.variable_stars (ztf_wanted_at) WHERE ztf_wanted_at IS NOT NULL');

        Science::grant($this->db, function ($message) {
            echo "    > $message\n";
        });
    }

    public function safeDown()
    {
        $this->execute('DROP TABLE science.ztf_observations');
        $this->execute(<<<SQL
ALTER TABLE science.variable_stars
    DROP COLUMN ztf_wanted_at,
    DROP COLUMN ztf_fetched_at,
    DROP COLUMN ztf_count,
    DROP COLUMN ztf_attempts,
    DROP COLUMN ztf_retry_after,
    DROP COLUMN ztf_error
SQL);
    }
}
