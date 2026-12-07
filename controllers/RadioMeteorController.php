<?php

namespace app\controllers;

use app\components\discoveries\radio\RadioMeteors;
use app\components\discoveries\Topic;
use app\components\discoveries\WorkshopAccess;
use app\components\radio\RadioCounts;
use app\models\RadioStation;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Műhely / Rádiós meteorészlelés (`/muhely/radiometeor`): the radio meteor stations on a map and in a list, and the
 * heatmap of the hourly counts of each. The stations are added on /admin/radio-allomasok, the data comes through the
 * API (controllers/api/v1/RadioController). See README-radiometeor.md.
 */
class RadioMeteorController extends Controller
{
    use WorkshopAccess;

    protected function topic(): ?Topic
    {
        return new RadioMeteors();
    }

    /**
     * The stations.
     */
    public function actionIndex()
    {
        $stations = RadioStation::find()->byName()->all();

        return $this->render('index', [
            'stations' => $stations,
            'stats' => RadioCounts::getStats(array_map(function (RadioStation $station) {
                return $station->id;
            }, $stations)),
        ]);
    }

    /**
     * A station with the heatmap of its counts.
     * @param int $id
     * @throws NotFoundHttpException
     */
    public function actionView(int $id)
    {
        $station = $this->findStation($id);

        return $this->render('view', [
            'station' => $station,
            'stats' => RadioCounts::getStats([$station->id])[$station->id] ?? null,
        ]);
    }

    /**
     * The hourly counts of whole days for the heatmap (web/js/radio-heatmap.js).
     * @param int $id
     * @return \yii\web\Response
     * @throws NotFoundHttpException
     * @throws BadRequestHttpException
     */
    public function actionData(int $id)
    {
        $station = $this->findStation($id);
        $from = Yii::$app->request->get('tol');
        $to = Yii::$app->request->get('ig');

        foreach ([$from, $to] as $day) {
            if (!is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                throw new BadRequestHttpException('Hibás dátum');
            }
        }

        return $this->asJson(RadioCounts::getDays($station->id, $from, $to));
    }

    /**
     * @param int $id
     * @return RadioStation
     * @throws NotFoundHttpException
     */
    private function findStation(int $id): RadioStation
    {
        $station = RadioStation::find()->ofId($id)->one();
        if ($station === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $station;
    }
}
