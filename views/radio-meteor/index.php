<?php

use app\components\discoveries\Discoveries;
use app\components\discoveries\radio\RadioMeteors;
use app\models\RadioStation;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $stations RadioStation[] */
/* @var $stats array by station id, see RadioCounts::getStats() */

$topic = new RadioMeteors();
$this->title = $topic->getTitle() . ' – Műhely';
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = $topic->getTitle();

$this->registerCssFile('/leaflet/leaflet.css?v=1.9.4');
$this->registerJsFile('/leaflet/leaflet.js?v=1.9.4', ['depends' => \app\assets\AppAsset::class]);
$this->registerJsFile('/js/radio-stations-map.js?v=' . filemtime(Yii::getAlias('@webroot/js/radio-stations-map.js')), [
    'depends' => \app\assets\AppAsset::class,
]);

$f = Yii::$app->formatter;
$markers = array_map(function (RadioStation $station) {
    return [
        'name' => $station->name,
        'lat' => (float)$station->latitude,
        'lng' => (float)$station->longitude,
        'url' => Url::to(['view', 'id' => $station->id]),
    ];
}, $stations);
?>
<div class="container discoveries radio-meteor pt-2 pb-5">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1><?= Html::encode($topic->getTitle()) ?></h1>
        <?php if (Discoveries::isAdmin()) { ?>
            <?= Html::a('<i class="fa fa-cog" aria-hidden="true"></i> Állomások kezelése', ['/admin/radio-stations'], ['class' => 'btn btn-outline-secondary']) ?>
        <?php } ?>
    </div>

    <p class="discoveries-intro">
        <strong>Rádiós meteordetektorok élő adatai.</strong>
        A meteorok ionizált nyomáról visszaverődik egy távoli adó jele, így a vevők nappal és felhős égnél is
        megszámolják a meteorokat. Az állomások óránként küldik az adataikat.
        Válassz egy állomást az adatai megtekintéséhez!
    </p>

    <?php if (!$stations) { ?>
        <p class="text-muted">Még nincs állomás.</p>
    <?php } else { ?>
        <div class="radio-map mb-4" data-radio-map data-stations="<?= Html::encode(Json::encode($markers)) ?>"
             role="region" aria-label="Az állomások térképe"></div>

        <div class="table-responsive">
            <table class="table table-hover radio-stations">
                <thead>
                <tr>
                    <th>Állomás</th>
                    <th>Helyszín</th>
                    <th>Frekvencia</th>
                    <th>Antenna</th>
                    <th>Utolsó adat (UT)</th>
                    <th>RMOB</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($stations as $station) {
                    $stat = $stats[$station->id] ?? null;
                    ?>
                    <tr>
                        <td><?= Html::a(Html::encode($station->name), ['view', 'id' => $station->id], ['class' => 'font-weight-bold']) ?></td>
                        <td>
                            <?= Html::encode($station->location_name ?? '') ?>
                            <div class="small text-muted"><?= Html::encode($station->getCoordinates()) ?></div>
                        </td>
                        <td class="text-nowrap"><?= Html::encode($station->getFrequency() ?? '–') ?></td>
                        <td><?= Html::encode($station->antenna ?? '–') ?></td>
                        <td class="text-nowrap">
                            <?php if ($stat) { ?>
                                <?= Html::encode(substr($stat['lastHour'], 0, 13) . 'h') ?>
                                <div class="small text-muted">utolsó 24 óra: <?= $f->asInteger($stat['last24']) ?> meteor</div>
                            <?php } else { ?>
                                <span class="text-muted">még nincs</span>
                            <?php } ?>
                        </td>
                        <td>
                            <?php if ($station->rmob_url) { ?>
                                <?= Html::a('RMOB <i class="fa fa-external-link" aria-hidden="true"></i>', $station->rmob_url, ['target' => '_blank', 'rel' => 'noopener']) ?>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>
