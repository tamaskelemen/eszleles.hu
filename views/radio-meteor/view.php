<?php

use app\components\discoveries\Discoveries;
use app\components\discoveries\radio\RadioMeteors;
use app\models\RadioStation;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $station RadioStation */
/* @var $stats array|null see RadioCounts::getStats() */

$topic = new RadioMeteors();
$this->title = $station->name . ' – ' . $topic->getTitle();
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = ['label' => $topic->getTitle(), 'url' => ['index']];
$this->params['breadcrumbs'][] = $station->name;

$this->registerCssFile('/leaflet/leaflet.css?v=1.9.4');
$this->registerJsFile('/leaflet/leaflet.js?v=1.9.4', ['depends' => \app\assets\AppAsset::class]);
$this->registerJsFile('/js/radio-stations-map.js?v=' . filemtime(Yii::getAlias('@webroot/js/radio-stations-map.js')), [
    'depends' => \app\assets\AppAsset::class,
]);
$this->registerJsFile('/js/radio-heatmap.js?v=' . filemtime(Yii::getAlias('@webroot/js/radio-heatmap.js')), [
    'depends' => \app\assets\AppAsset::class,
]);

$f = Yii::$app->formatter;
$facts = array_filter([
    'Helyszín' => $station->location_name,
    'Koordináták' => $station->getCoordinates(),
    'Frekvencia' => $station->getFrequency(),
    'Adó' => $station->getTransmitter() ? $station->getTransmitter()['name'] : null,
    'Antenna' => $station->antenna,
    'Antenna iránya' => $station->getAntennaDirection(),
    'Vevő' => $station->receiver,
], function ($value) {
    return $value !== null && $value !== '';
});
?>
<div class="container discoveries radio-meteor pt-2 pb-5">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1><?= Html::encode($station->name) ?></h1>
        <div class="d-flex flex-wrap" style="gap: .5rem">
            <?php if ($station->rmob_url) { ?>
                <?= Html::a('RMOB <i class="fa fa-external-link" aria-hidden="true"></i>', $station->rmob_url,
                    ['class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank', 'rel' => 'noopener']) ?>
            <?php } ?>
            <?php if (Discoveries::isAdmin()) { ?>
                <?= Html::a('Szerkesztés', ['/admin/radio-station-update', 'id' => $station->id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
            <?php } ?>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-md-6">
            <dl class="radio-facts">
                <?php foreach ($facts as $label => $value) { ?>
                    <dt><?= Html::encode($label) ?></dt>
                    <dd><?= Html::encode($value) ?></dd>
                <?php } ?>
                <?php if ($stats) { ?>
                    <dt>Adatok</dt>
                    <dd>
                        <?= Html::encode(str_replace('-', '. ', $stats['first'])) ?>. –
                        <?= Html::encode(str_replace('-', '. ', $stats['last'])) ?>.
                        (<?= $f->asInteger($stats['hours']) ?> óra)
                    </dd>
                <?php } ?>
            </dl>
            <?php if ($station->description) { ?>
                <p><?= nl2br(Html::encode($station->description)) ?></p>
            <?php } ?>
        </div>
        <div class="col-md-6">
            <div class="radio-map radio-map--small" data-radio-map data-zoom="8" data-stations="<?= Html::encode(Json::encode([[
                'name' => $station->name,
                'lat' => (float)$station->latitude,
                'lng' => (float)$station->longitude,
            ]])) ?>" role="region" aria-label="Az állomás helye"></div>
        </div>
    </div>

    <h2 class="h4">Óránkénti meteorszámok</h2>
    <p>
        Fent az egyes napok összege, alatta minden oszlop egy nap, minden négyzet egy óra (világidő, UT): a kék kevés,
        a piros sok meteort jelent, a fekete órákról nincs adat. A halványabb oszlopú napokról nincs meg mind a 24 óra,
        ezért az összegük kevesebb a valóságosnál.
    </p>

    <?php if ($stats === null) { ?>
        <p class="text-muted">Az állomás még nem küldött adatot.</p>
    <?php } else { ?>
        <?= $this->render('_heatmap', [
            'url' => Url::to(['data', 'id' => $station->id]),
            'first' => $stats['first'],
            'last' => $stats['last'],
        ]) ?>
    <?php } ?>

    <?php if ($station->getTransmitter()) { ?>
        <div class="mt-5">
            <?= $this->render('_coverage', ['station' => $station]) ?>
        </div>
    <?php } ?>
</div>
