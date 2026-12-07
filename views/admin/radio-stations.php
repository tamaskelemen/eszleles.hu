<?php

use app\models\RadioStation;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $stations RadioStation[] */
/* @var $stats array by station id, see RadioCounts::getStats() */

$this->title = 'Rádióállomások';
$f = Yii::$app->formatter;
?>
<div class="admin-radio-stations container pt-4">
    <h1><?= Html::encode($this->title) ?></h1>

    <p class="text-muted">
        A rádiós meteordetektorok, amelyek a
        <?= Html::a('Műhely / Rádiós meteorészlelés', ['/radio-meteor/index']) ?> oldalon látszanak. Minden állomás
        saját API tokennel küldi az óránkénti adatait (leírás: README-radiometeor.md).
    </p>

    <p><?= Html::a('Új állomás', ['/admin/radio-station-create'], ['class' => 'btn btn-primary']) ?></p>

    <div class="table-responsive">
        <table class="table table-sm table-striped">
            <thead>
            <tr>
                <th>Név</th>
                <th>Helyszín</th>
                <th>Frekvencia</th>
                <th>API token</th>
                <th>Utolsó feltöltés</th>
                <th>Adatok</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($stations as $station) {
                $stat = $stats[$station->id] ?? null;
                ?>
                <tr>
                    <td><?= Html::a(Html::encode($station->name), ['/admin/radio-station-update', 'id' => $station->id]) ?></td>
                    <td><?= Html::encode($station->location_name ?? $station->getCoordinates()) ?></td>
                    <td><?= Html::encode($station->getFrequency() ?? '') ?></td>
                    <td><?= $station->api_token_hint ? '…' . Html::encode($station->api_token_hint) : '<span class="text-danger">nincs</span>' ?></td>
                    <td><?= $station->last_upload_at ? Html::encode($f->asDatetime($station->last_upload_at, 'yyyy. MM. dd. HH:mm')) : '–' ?></td>
                    <td>
                        <?= $stat ? Html::encode($f->asInteger($stat['hours']) . ' óra, utolsó: ' . substr($stat['lastHour'], 0, 13) . 'h UT') : '–' ?>
                    </td>
                </tr>
            <?php } ?>
            <?php if (!$stations) { ?>
                <tr><td colspan="6" class="text-muted">Még nincs állomás.</td></tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
</div>
