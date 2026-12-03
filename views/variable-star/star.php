<?php

use app\components\discoveries\variable\LightCurve;
use app\components\discoveries\variable\VariableStars;
use app\models\science\VariableMeasurement;
use app\models\science\VariableStar;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $star VariableStar */
/* @var $measurements VariableMeasurement[] by time */

$topic = new VariableStars();
$this->title = $star->name . ' – ' . $topic->getTitle();
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = ['label' => $topic->getTitle(), 'url' => ['index']];
$this->params['breadcrumbs'][] = $star->name;

$f = Yii::$app->formatter;
// the times of the observations are in UT
$utc = clone $f;
$utc->timeZone = 'UTC';
$decimal = function ($value, int $digits) use ($f) {
    return $value === null ? '–' : $f->asDecimal($value, $digits);
};
$flagLabels = VariableMeasurement::getFlagLabels();
// a JD without the thousands grouping
$jd = function ($value, int $digits) {
    return $value === null ? '–' : number_format($value, $digits, ',', '');
};

$jdTime = function ($jd) use ($utc) {
    return $jd === null ? '–' : $utc->asDatetime((int)round(LightCurve::toUnix($jd)), 'php:Y.m.d. H:i:s');
};
?>
<div class="container discoveries pt-2 pb-5">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1><?= Html::encode($star->name) ?></h1>
        <?= Html::a('VSX <i class="fa fa-external-link" aria-hidden="true"></i>', $star->getVsxUrl(),
            ['class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank', 'rel' => 'noopener']) ?>
    </div>

    <?= $this->render('_star-facts', ['star' => $star, 'measurements' => $measurements]) ?>

    <?= $this->render('_star-curve', ['star' => $star, 'measurements' => $measurements]) ?>

    <?= $this->render('_star-compare', ['star' => $star, 'measurements' => $measurements]) ?>

    <h2 class="h4 mt-4">Mérések</h2>
    <div class="table-responsive">
        <table class="table table-sm fits-phot__table">
            <thead>
            <tr>
                <th>Időpont (UT)</th>
                <th class="text-right">JD</th>
                <th class="text-right">Fényesség</th>
                <th>Sáv</th>
                <th class="text-right">S/N</th>
                <th class="text-right">Összeh.</th>
                <th>Megjegyzés</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach (array_reverse($measurements) as $m) {
                $flags = array_map(function ($flag) use ($flagLabels) { return $flagLabels[$flag] ?? $flag; }, $m->flags ?: []); ?>
                <tr class="<?= !$m->hasValue() || $m->isDoubtful() ? 'is-doubtful' : '' ?>">
                    <td class="text-nowrap"><?= $jdTime($m->jd) ?></td>
                    <td class="text-right"><?= $jd($m->jd, 5) ?></td>
                    <td class="text-right text-nowrap"><strong><?= Html::encode($m->getValueLabel()) ?></strong></td>
                    <td><?= Html::encode($m->band) ?><?= $m->method === VariableMeasurement::METHOD_ESTIMATED ? ' <small class="text-muted">becsült</small>' : '' ?></td>
                    <td class="text-right"><?= $m->snr !== null && $m->snr > 0 ? $decimal($m->snr, 0) : '' ?></td>
                    <td class="text-right"><?= $m->comparison_count ?? '' ?></td>
                    <td class="small"><?= Html::encode(implode(', ', $flags)) ?></td>
                    <td class="text-nowrap"><?= Html::a('feltöltés', ['view', 'id' => $m->file->upload_id], ['class' => 'small']) ?></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
</div>
