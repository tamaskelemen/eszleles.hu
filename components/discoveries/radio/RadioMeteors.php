<?php

namespace app\components\discoveries\radio;

use app\components\discoveries\Topic;
use app\models\RadioStation;

/**
 * Rádiós meteorészlelés: the hourly counts of the radio meteor detectors (RMOB stations), sent by the stations
 * through the API. See README-radiometeor.md.
 */
class RadioMeteors extends Topic
{
    public function getTitle(): string
    {
        return 'Rádiós meteorészlelés';
    }

    public function getDescription(): string
    {
        return 'Rádiós meteordetektorok élő adatai: óránként hány meteor nyomáról verődött vissza a rádiójel az '
            . 'állomásokon, nappal és felhős égnél is.';
    }

    public function getUrl()
    {
        return ['/radio-meteor/index'];
    }

    public function getIcon(): string
    {
        return 'fa-signal';
    }

    public function getSummary(): ?string
    {
        $count = (int)RadioStation::find()->count();

        return $count ? "$count állomás" : null;
    }
}
