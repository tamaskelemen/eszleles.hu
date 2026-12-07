<?php

use app\models\RadioStation;
use yii\helpers\Html;
use yii\helpers\Json;

/* @var $this yii\web\View */
/* @var $station RadioStation with a transmitter */

$transmitter = $station->getTransmitter();
$this->registerJsFile('/js/radio-coverage.js?v=' . filemtime(Yii::getAlias('@webroot/js/radio-coverage.js')), [
    'depends' => \app\assets\AppAsset::class,
]);
$config = [
    'height' => 100,
    'transmitter' => [
        'name' => $transmitter['name'],
        'lat' => $transmitter['latitude'],
        'lng' => $transmitter['longitude'],
        'sector' => $transmitter['sector'],
    ],
    'station' => [
        'name' => $station->name,
        'lat' => (float)$station->latitude,
        'lng' => (float)$station->longitude,
        'azimuth' => $station->antenna_azimuth === null ? null : (int)$station->antenna_azimuth,
    ],
];
?>
<h2 class="h4 radio-coverage__title" id="hol-eszlel"><a class="anchor-link" href="#hol-eszlel">Hol észlel az állomás?</a></h2>
<p>
    Az állomás a(z) <?= Html::encode($transmitter['name']) ?> adó (<?= Html::encode($transmitter['place']) ?>) jelét
    figyeli: akkor hall egy meteort, ha annak ionizált nyoma kb. 100 km magasan éppen az állomás felé veri vissza az adó
    jelét. A térkép azt mutatja, merre lehetnek ezek a meteorok: minél sötétebb a szín, annál több meteort hallhat
    onnan az állomás. Vidd az egeret a térkép fölé az értékekért.
    <?= Html::a('Hogyan készül a térkép?', '/tudastar/10-hol-eszlel-egy-allomas') ?>
</p>

<div class="radio-map radio-coverage mb-2" data-radio-coverage data-config="<?= Html::encode(Json::encode($config)) ?>"
     role="region" aria-label="Az állomás észlelési területe"></div>

<div class="radio-coverage__legend mb-4">
    <span>kevés</span>
    <span class="radio-coverage__ramp" aria-hidden="true"></span>
    <span>sok meteor</span>
    <span class="radio-coverage__dot radio-coverage__dot--transmitter" aria-hidden="true"></span>
    <span>adó</span>
    <span class="radio-coverage__dot radio-coverage__dot--station" aria-hidden="true"></span>
    <span>állomás</span>
</div>
