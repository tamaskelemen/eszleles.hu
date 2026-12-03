<?php

use app\components\discoveries\variable\LightCurve;
use app\models\science\VariableMeasurement;
use app\models\science\VariableStar;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $star VariableStar */
/* @var $measurements VariableMeasurement[] by time */

$utc = clone Yii::$app->formatter;
$utc->timeZone = 'UTC';
$flagLabels = VariableMeasurement::getFlagLabels();
$recent = array_slice(array_reverse($measurements), 0, 5);
$latest = $measurements ? end($measurements) : null;
?>
<div class="row">
    <div class="col-lg-4">
        <?= $this->render('_star-facts', ['star' => $star, 'measurements' => $measurements,
            'columns' => ['col-5', 'col-7']]) ?>

        <?php if ($recent) { ?>
            <h3 class="h6">Legutóbbi mérések</h3>
            <table class="table table-sm fits-phot__table mb-3">
                <tbody>
                <?php foreach ($recent as $m) {
                    $flags = array_map(function ($flag) use ($flagLabels) { return $flagLabels[$flag] ?? $flag; }, $m->flags ?: []); ?>
                    <tr class="<?= !$m->hasValue() || $m->isDoubtful() ? 'is-doubtful' : '' ?>"<?= $flags ? ' title="' . Html::encode(implode(', ', $flags)) . '"' : '' ?>>
                        <td class="text-nowrap">
                            <?= Html::a($m->jd === null ? '–' : $utc->asDatetime((int)round(LightCurve::toUnix($m->jd)), 'php:Y.m.d. H:i'),
                                ['view', 'id' => $m->file->upload_id]) ?>
                        </td>
                        <td class="text-right text-nowrap"><?= Html::encode($m->getValueLabel()) ?></td>
                        <td><?= Html::encode($m->band) ?><?= $m->method === VariableMeasurement::METHOD_ESTIMATED ? ' <small class="text-muted">becs.</small>' : '' ?></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        <?php } ?>

        <div class="d-flex flex-wrap" style="gap: .5rem">
            <?= Html::a('Csillag adatlapja', $star->getUrl(), ['class' => 'btn btn-sm btn-primary']) ?>
            <?= Html::a('VSX <i class="fa fa-external-link" aria-hidden="true"></i>', $star->getVsxUrl(),
                ['class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank', 'rel' => 'noopener']) ?>
            <?php if ($latest) { ?>
                <?= Html::a('Utolsó feltöltés', ['view', 'id' => $latest->file->upload_id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
            <?php } ?>
        </div>
    </div>
    <div class="col-lg-8 mt-3 mt-lg-0">
        <?= $this->render('_star-curve', ['star' => $star, 'measurements' => $measurements]) ?>
    </div>
</div>
