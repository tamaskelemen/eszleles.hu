<?php

use app\components\science\Science;
use yii\db\Migration;

/**
 * Műhely / Változócsillagok (README-valtozocsillagok.md): the AAVSO observations shown with ours on the star page are
 * kept, so a time span of a star is asked from AAVSO only once (`components/discoveries/variable/Aavso`).
 *
 * - `science.aavso_observations`: one per AAVSO observation, by its AAVSO id (a span fetched again adds nothing twice).
 * - `science.variable_stars.aavso_from_jd` / `aavso_to_jd`: the time span already fetched for the star (null: none);
 *   `aavso_fetched_at`: the last fetch.
 */
class m261203_120000_create_aavso_observations extends Migration
{
    public function safeUp()
    {
        $this->execute(<<<SQL
CREATE TABLE science.aavso_observations (
    id bigint PRIMARY KEY,
    variable_star_id integer NOT NULL REFERENCES science.variable_stars(id) ON DELETE CASCADE,
    jd double precision NOT NULL,
    magnitude double precision NOT NULL,
    uncertainty double precision,
    band varchar(8) NOT NULL,
    fainter_than boolean NOT NULL DEFAULT false,
    obscode varchar(16),
    obstype varchar(8),
    fetched_at timestamptz NOT NULL DEFAULT now()
)
SQL);
        $this->execute('CREATE INDEX idx_science_aavso_observations_star ON science.aavso_observations (variable_star_id, jd)');

        $this->execute(<<<SQL
ALTER TABLE science.variable_stars
    ADD COLUMN aavso_from_jd double precision,
    ADD COLUMN aavso_to_jd double precision,
    ADD COLUMN aavso_fetched_at timestamptz
SQL);

        Science::grant($this->db, function ($message) {
            echo "    > $message\n";
        });
    }

    public function safeDown()
    {
        $this->execute('DROP TABLE science.aavso_observations');
        $this->execute(<<<SQL
ALTER TABLE science.variable_stars
    DROP COLUMN aavso_from_jd,
    DROP COLUMN aavso_to_jd,
    DROP COLUMN aavso_fetched_at
SQL);
    }
}
