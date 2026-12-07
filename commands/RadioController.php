<?php

namespace app\commands;

use app\components\radio\RadioCounts;
use app\models\RadioStation;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Radio meteor counts (README-radiometeor.md).
 */
class RadioController extends Controller
{
    /**
     * Imports an RMOB .dat file (hourly counts in UT) for a station. It can be run again: the hours already saved get
     * the new count.
     * @param int $stationId the id of the station (/admin/radio-allomasok)
     * @param string $file path of the .dat file
     */
    public function actionImport(int $stationId, string $file)
    {
        $station = RadioStation::find()->ofId($stationId)->one();
        if ($station === null) {
            $this->stderr("Nincs ilyen állomás: $stationId\n");
            return ExitCode::DATAERR;
        }
        if (!is_readable($file)) {
            $this->stderr("Nem olvasható: $file\n");
            return ExitCode::NOINPUT;
        }

        $errors = [];
        $counts = RadioCounts::parseRmob(file_get_contents($file), $errors);
        foreach ($errors as $line => $error) {
            $this->stderr("$line. sor: $error\n");
        }
        $saved = RadioCounts::save($station->id, $counts);
        $this->stdout("{$station->name}: $saved óra mentve.\n");

        return ExitCode::OK;
    }
}
