<?php

use app\components\discoveries\variable\VariableStars;
use app\models\science\FitsFile;
use app\models\science\FitsUpload;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\LinkPager;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider of FitsUpload */
/* @var $counts array[] by upload id: files, solved, bytes, thumbnail (file id), first, last, statuses */

$topic = new VariableStars();
$this->title = $topic->getTitle() . ' – Műhely';
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = $topic->getTitle();
$f = Yii::$app->formatter;
// the times of the observations are in UT
$utc = clone $f;
$utc->timeZone = 'UTC';
/** @var FitsUpload[] $uploads */
$uploads = $dataProvider->getModels();
?>
<div class="container discoveries pt-2 pb-5">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1><?= Html::encode($topic->getTitle()) ?></h1>
        <a class="btn btn-primary" href="<?= Url::to(['upload']) ?>"><i class="fa fa-upload" aria-hidden="true"></i> FITS feltöltése</a>
    </div>
    <p class="text-muted">
        Tölts fel FITS fájlokat (egy stacket vagy egy éjszaka nyers képeit): a feldolgozó beolvassa a fejlécüket,
        plate solvingolja őket és előnézetet készít. A változócsillagok fényességének mérése a következő lépés.
        A FITS fájlokat a feldolgozás után töröljük, csak az eredmények és az előnézet maradnak.
    </p>

    <?php if (!$uploads) { ?>
        <div class="alert alert-secondary">Még nincs feltöltés.</div>
    <?php } else { ?>
        <div class="table-responsive">
            <table class="table table-sm fits-uploads">
                <thead>
                <tr>
                    <th></th>
                    <th>Feltöltés</th>
                    <th>Célcsillag</th>
                    <th>Észlelés ideje (UT)</th>
                    <th class="text-right">Fájlok</th>
                    <th>Állapot</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($uploads as $upload) {
                    $c = $counts[$upload->id] ?? ['files' => 0, 'solved' => 0, 'bytes' => 0, 'statuses' => []];
                    $url = Url::to(['view', 'id' => $upload->id]); ?>
                    <tr>
                        <td class="fits-uploads__thumb">
                            <?php if (!empty($c['thumbnail'])) { ?>
                                <a href="<?= $url ?>"><img src="<?= Url::to(['preview', 'id' => $c['thumbnail'], 'meret' => 'kicsi']) ?>" alt="" loading="lazy"></a>
                            <?php } ?>
                        </td>
                        <td>
                            <a href="<?= $url ?>"><?= $f->asDatetime($upload->created_at, 'php:Y.m.d. H:i') ?></a>
                            <small class="d-block text-muted"><?= Html::encode($upload->user->name ?? '–') ?></small>
                            <?php if ($upload->note) { ?>
                                <small class="d-block"><?= Html::encode(mb_strimwidth($upload->note, 0, 80, '…')) ?></small>
                            <?php } ?>
                        </td>
                        <td><?= Html::encode($upload->target ?? '–') ?></td>
                        <td class="text-nowrap">
                            <?php if (!empty($c['first'])) { ?>
                                <?= $utc->asDatetime($c['first'], 'php:Y.m.d. H:i') ?>
                                <?php if ($c['last'] !== $c['first']) { ?>– <?= $utc->asDatetime($c['last'], 'php:H:i') ?><?php } ?>
                            <?php } else { ?>–<?php } ?>
                        </td>
                        <td class="text-right text-nowrap">
                            <?= $c['files'] ?> db · <?= $f->asShortSize($c['bytes'], 0) ?>
                            <small class="d-block text-muted"><?= $c['solved'] ?> plate solvingolva</small>
                        </td>
                        <td>
                            <?php foreach ($c['statuses'] as $status => $n) { ?>
                                <span class="badge badge-<?= FitsFile::STATUS_CLASSES[$status] ?? 'secondary' ?>"><?= Html::encode(FitsFile::getStatusLabels()[$status] ?? $status) ?>: <?= $n ?></span>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
        <?= LinkPager::widget(['pagination' => $dataProvider->getPagination()]) ?>
    <?php } ?>
</div>
