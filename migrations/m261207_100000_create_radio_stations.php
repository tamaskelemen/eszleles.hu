<?php

use yii\db\Migration;

/**
 * Műhely / Rádiós meteorészlelés (README-radiometeor.md): the radio meteor detectors (RMOB stations) and their hourly
 * counts.
 *
 * - `radio_stations`: added by the admins; soft deleted (`deleted_at`), their counts are kept. Each station has its
 *   own API token, only its SHA-256 is stored (`api_token_hash`), the last 4 characters are shown to recognise it.
 * - `radio_meteor_counts`: the number of meteor echoes of a station in an hour (UT), one row per hour. The API and
 *   the import upsert, so a corrected count simply replaces the old one.
 */
class m261207_100000_create_radio_stations extends Migration
{
    public function safeUp()
    {
        $this->execute(<<<SQL
CREATE TABLE radio_stations (
    id serial PRIMARY KEY,
    name varchar(120) NOT NULL,
    location_name varchar(120),
    latitude double precision NOT NULL CHECK (latitude BETWEEN -90 AND 90),
    longitude double precision NOT NULL CHECK (longitude BETWEEN -180 AND 180),
    frequency_mhz numeric(10, 4),
    antenna varchar(255),
    receiver varchar(255),
    rmob_url varchar(500),
    description text,
    api_token_hash char(64) UNIQUE,
    api_token_hint varchar(8),
    api_token_created_at timestamptz,
    last_upload_at timestamptz,
    created_by integer REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    deleted_at timestamp,
    deleted_by integer
)
SQL);

        $this->execute(<<<SQL
CREATE TABLE radio_meteor_counts (
    station_id integer NOT NULL REFERENCES radio_stations(id) ON DELETE RESTRICT,
    hour timestamptz NOT NULL,
    count integer NOT NULL CHECK (count >= 0),
    updated_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (station_id, hour)
)
SQL);
    }

    public function safeDown()
    {
        $this->dropTable('radio_meteor_counts');
        $this->dropTable('radio_stations');
    }
}
