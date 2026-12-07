<?php

use yii\db\Migration;

/**
 * Műhely / Rádiós meteorészlelés: the transmitter a station listens to (a key of RadioStation::TRANSMITTERS) and the
 * direction of its antenna, for the map of where the station can detect meteors (web/js/radio-coverage.js). The
 * stations on 143,05 MHz listen to GRAVES.
 */
class m261207_160000_add_radio_station_transmitter extends Migration
{
    public function safeUp()
    {
        $this->addColumn('radio_stations', 'transmitter', $this->string(32));
        $this->addColumn('radio_stations', 'antenna_azimuth', $this->smallInteger());
        $this->execute('ALTER TABLE radio_stations ADD CONSTRAINT radio_stations_antenna_azimuth_check
            CHECK (antenna_azimuth BETWEEN 0 AND 359)');
        $this->execute("UPDATE radio_stations SET transmitter = 'graves' WHERE frequency_mhz BETWEEN 143.04 AND 143.06");
    }

    public function safeDown()
    {
        $this->dropColumn('radio_stations', 'antenna_azimuth');
        $this->dropColumn('radio_stations', 'transmitter');
    }
}
