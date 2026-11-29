<?php

use app\models\science\PlateSolution;
use yii\helpers\Html;
use yii\widgets\LinkPager;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $status string|null */
/* @var $hint string|null */
/* @var $previews string[] */
/* @var $observations array[] */

$this->title = 'Tudomány – eredmények';
$f = Yii::$app->formatter;

$button = function ($label, $params, $active) {
    return Html::a(Html::encode($label), array_merge(['/science/results'], array_filter($params)),
        ['class' => 'btn btn-sm ' . ($active ? 'btn-primary' : 'btn-outline-secondary')]);
};
?>
<div class="science container pt-4">
    <h1>Tudomány</h1>
    <?= $this->render('_nav') ?>

    <div class="mb-2">
        <?= $button('Mind', ['hint' => $hint], !$status) ?>
        <?= $button('Megoldva', ['status' => 'solved', 'hint' => $hint], $status === 'solved') ?>
        <?= $button('Nem sikerült', ['status' => 'failed', 'hint' => $hint], $status === 'failed') ?>
    </div>
    <div class="mb-3">
        <?= $button('Bármely objektum', ['status' => $status], !$hint) ?>
        <?= $button('Objektum a képen', ['status' => $status, 'hint' => 'in'], $hint === 'in') ?>
        <?= $button('Objektum nincs a képen', ['status' => $status, 'hint' => 'out'], $hint === 'out') ?>
        <?= $button('Nincs azonosított objektum', ['status' => $status, 'hint' => 'none'], $hint === 'none') ?>
    </div>

    <p class="text-muted"><?= $dataProvider->getTotalCount() ?> kép</p>

    <div class="table-responsive">
        <table class="table table-sm science-table">
            <thead>
            <tr>
                <th>Kép</th>
                <th>Eredmény</th>
                <th>Középpont (RA / Dec)</th>
                <th>Látómező</th>
                <th>Lépték</th>
                <th>Felfelé</th>
                <th>Azonosított objektum</th>
                <th>Mikor</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($dataProvider->getModels() as $solution) { /* @var $solution PlateSolution */ ?>
                <tr>
                    <td><?= $this->render('_image', ['imageId' => $solution->image_id, 'previews' => $previews, 'observations' => $observations]) ?></td>
                    <td><?= $this->render('_result', ['result' => $solution->status]) ?></td>
                    <?php if ($solution->isSolved()) { ?>
                        <td class="text-nowrap"><small><?= PlateSolution::formatRa($solution->ra) ?><br><?= PlateSolution::formatDec($solution->dec) ?></small></td>
                        <td class="text-nowrap"><?= $solution->getFieldLabel() ?></td>
                        <td class="text-nowrap"><?= number_format($solution->pixel_scale, 2, ',', ' ') ?>″/px</td>
                        <td class="text-nowrap"><?= round($solution->orientation) ?>°<?= $solution->mirrored ? ' <small class="text-warning">tükrözött</small>' : '' ?></td>
                    <?php } else { ?>
                        <td colspan="4" class="text-muted">–</td>
                    <?php } ?>
                    <td><?= $this->render('_hint', ['solution' => $solution]) ?></td>
                    <td class="text-nowrap"><small><?= $f->asDatetime($solution->solved_at, 'php:Y.m.d. H:i') ?></small></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
    <?= LinkPager::widget(['pagination' => $dataProvider->pagination]) ?>
</div>
