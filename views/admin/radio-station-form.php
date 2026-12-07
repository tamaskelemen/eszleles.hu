<?php

use app\models\RadioStation;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ActiveForm;

/* @var $this yii\web\View */
/* @var $station RadioStation */
/* @var $token string|null a token just made, shown only now */

$this->title = $station->isNewRecord ? 'Új rádióállomás' : 'Rádióállomás: ' . $station->name;
$f = Yii::$app->formatter;

$this->registerCssFile('/leaflet/leaflet.css?v=1.9.4');
$this->registerJsFile('/leaflet/leaflet.js?v=1.9.4', ['depends' => \app\assets\AppAsset::class]);
$this->registerJsFile('/js/radio-stations-map.js?v=' . filemtime(Yii::getAlias('@webroot/js/radio-stations-map.js')), [
    'depends' => \app\assets\AppAsset::class,
]);
$apiUrl = Url::to('/api/v1/radio/counts', true);
?>
<div class="admin-radio-station container pt-4 pb-5">
    <p><?= Html::a('← Vissza a listához', ['/admin/radio-stations']) ?></p>

    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1><?= Html::encode($this->title) ?></h1>
        <?php if (!$station->isNewRecord) { ?>
            <?= Html::a('Megtekintés', ['/radio-meteor/view', 'id' => $station->id], ['class' => 'btn btn-outline-secondary']) ?>
        <?php } ?>
    </div>

    <?php if ($token !== null) { ?>
        <div class="alert alert-warning">
            <p class="mb-2"><strong>Az állomás új API tokenje.</strong> Most másold ki, később nem lehet megnézni (csak
                újat lehet kérni helyette):</p>
            <p><code class="radio-token" style="user-select: all"><?= Html::encode($token) ?></code></p>
            <p class="mb-1">Feltöltés egy RMOB .dat fájlból:</p>
            <pre class="mb-0 small"><code>curl -X POST <?= Html::encode($apiUrl) ?> \
  -H "Authorization: Bearer <?= Html::encode($token) ?>" \
  -H "Content-Type: text/plain" \
  --data-binary @RMOB-202609.dat</code></pre>
        </div>
    <?php } ?>

    <div class="row">
        <div class="col-lg-7 col-12">
            <?php $form = ActiveForm::begin(); ?>

            <?= $form->field($station, 'name')->textInput(['maxlength' => true, 'placeholder' => 'pl. VCSE Budapest']) ?>

            <?= $form->field($station, 'location_name')->textInput(['maxlength' => true, 'placeholder' => 'pl. Budapest, XII. kerület']) ?>

            <div class="form-row">
                <div class="col-sm-6">
                    <?= $form->field($station, 'latitude')->textInput(['id' => 'radio-latitude', 'inputmode' => 'decimal', 'placeholder' => '47.49790']) ?>
                </div>
                <div class="col-sm-6">
                    <?= $form->field($station, 'longitude')->textInput(['id' => 'radio-longitude', 'inputmode' => 'decimal', 'placeholder' => '19.04020']) ?>
                </div>
            </div>
            <div class="radio-map radio-map--small mb-3" data-radio-map data-latitude-input="radio-latitude"
                 data-longitude-input="radio-longitude" role="region" aria-label="Kattints a térképre az állomás helyéhez"></div>
            <p class="small text-muted mt-n2">Kattints a térképre, vagy húzd a jelölőt az állomás helyére.</p>

            <?= $form->field($station, 'frequency_mhz')->textInput(['inputmode' => 'decimal', 'placeholder' => 'pl. 143.050'])
                ->hint('A figyelt adó frekvenciája (pl. GRAVES: 143,050 MHz).') ?>

            <div class="form-row">
                <div class="col-sm-7">
                    <?= $form->field($station, 'transmitter')->dropDownList(RadioStation::getTransmitterOptions(), ['prompt' => '– nincs megadva –'])
                        ->hint('Ebből rajzolja ki az oldal, hol észlelhet meteorokat az állomás.') ?>
                </div>
                <div class="col-sm-5">
                    <?= $form->field($station, 'antenna_azimuth')->textInput(['inputmode' => 'numeric', 'placeholder' => 'pl. 270'])
                        ->hint('0 = észak, 90 = kelet, 270 = nyugat. Üresen: minden irányba egyformán.') ?>
                </div>
            </div>

            <?= $form->field($station, 'antenna')->textInput(['maxlength' => true, 'placeholder' => 'pl. 3 elemes Yagi, ÉNy felé']) ?>

            <?= $form->field($station, 'receiver')->textInput(['maxlength' => true, 'placeholder' => 'pl. RTL-SDR + SpectrumLab']) ?>

            <?= $form->field($station, 'rmob_url')->textInput(['maxlength' => true, 'placeholder' => 'https://www.rmob.org/…']) ?>

            <?= $form->field($station, 'description')->textarea(['rows' => 4]) ?>

            <?= Html::submitButton('Mentés', ['class' => 'btn btn-primary']) ?>

            <?php ActiveForm::end(); ?>
        </div>

        <?php if (!$station->isNewRecord) { ?>
            <div class="col-lg-5 col-12 mt-4 mt-lg-0">
                <h2 class="h5">API token</h2>
                <p class="small"><?= Html::a('API dokumentáció', ['/api/docs/index']) ?></p>
                <?php if ($station->api_token_hint) { ?>
                    <p>
                        Aktív token: <code>…<?= Html::encode($station->api_token_hint) ?></code>,
                        készült: <?= Html::encode($f->asDatetime($station->api_token_created_at, 'yyyy. MM. dd. HH:mm')) ?>.
                        <br>Utolsó feltöltés: <?= $station->last_upload_at ? Html::encode($f->asDatetime($station->last_upload_at, 'yyyy. MM. dd. HH:mm')) : 'még nem volt' ?>.
                    </p>
                <?php } else { ?>
                    <p class="text-danger">Nincs aktív token, az állomás nem tud adatot küldeni.</p>
                <?php } ?>
                <p class="d-flex flex-wrap" style="gap: .5rem">
                    <?= Html::a($station->api_token_hint ? 'Új token' : 'Token készítése', ['/admin/radio-station-token', 'id' => $station->id], [
                        'class' => 'btn btn-outline-primary btn-sm',
                        'data' => ['method' => 'post'] + ($station->api_token_hint
                                ? ['confirm' => 'A régi token azonnal megszűnik, az állomáson ki kell cserélni. Folytatod?'] : []),
                    ]) ?>
                    <?php if ($station->api_token_hint) { ?>
                        <?= Html::a('Visszavonás', ['/admin/radio-station-revoke', 'id' => $station->id], [
                            'class' => 'btn btn-outline-danger btn-sm',
                            'data' => ['method' => 'post', 'confirm' => 'A token azonnal megszűnik, új nem készül. Folytatod?'],
                        ]) ?>
                    <?php } ?>
                </p>

                <h2 class="h5 mt-4">Törlés</h2>
                <p class="small text-muted">Az állomás eltűnik az oldalról, a tokenje megszűnik, az adatai megmaradnak.</p>
                <?= Html::a('Állomás törlése', ['/admin/radio-station-delete', 'id' => $station->id], [
                    'class' => 'btn btn-outline-danger btn-sm',
                    'data' => ['method' => 'post', 'confirm' => 'Biztosan törlöd az állomást?'],
                ]) ?>
            </div>
        <?php } ?>
    </div>
</div>
