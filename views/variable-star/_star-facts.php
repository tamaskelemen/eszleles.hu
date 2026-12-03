<?php

use app\components\discoveries\variable\LightCurve;
use app\models\science\VariableMeasurement;
use app\models\science\VariableStar;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $star VariableStar */
/* @var $measurements VariableMeasurement[] by time */
/* @var $columns string[] the classes of the term and the description column (optional) */

[$dtClass, $ddClass] = $columns ?? ['col-sm-3', 'col-sm-9'];
$f = Yii::$app->formatter;
$decimal = function ($value, int $digits) use ($f) {
    return $value === null ? '–' : $f->asDecimal($value, $digits);
};

$values = array_filter($measurements, function (VariableMeasurement $m) { return $m->hasValue(); });
$limits = array_filter($measurements, function (VariableMeasurement $m) { return $m->upper_limit && $m->magnitude !== null; });
$nights = count(array_unique(array_map(function (VariableMeasurement $m) { return floor($m->jd - 0.5); },
    array_filter($measurements, function (VariableMeasurement $m) { return $m->jd !== null; }))));
$uploads = count(array_unique(array_map(function (VariableMeasurement $m) { return $m->file->upload_id; }, $measurements)));

// the measured range per band
$bands = [];
foreach ($values as $m) {
    $b = &$bands[$m->band];
    $b['min'] = min($b['min'] ?? INF, $m->magnitude);
    $b['max'] = max($b['max'] ?? -INF, $m->magnitude);
    $b['n'] = ($b['n'] ?? 0) + 1;
    unset($b);
}
?>
<dl class="row mb-3">
    <dt class="<?= $dtClass ?>">Típus (VSX)</dt>
    <dd class="<?= $ddClass ?>"><?= $this->render('_var-type', ['type' => $star->var_type]) ?></dd>
    <dt class="<?= $dtClass ?>">Fényesség (VSX)</dt>
    <dd class="<?= $ddClass ?>"><?= Html::encode($star->getRangeLabel()) ?></dd>
    <?php if ($star->period) { ?>
        <dt class="<?= $dtClass ?>">Periódus (VSX)</dt>
        <dd class="<?= $ddClass ?>">
            <?= Html::encode(LightCurve::formatPeriod($star->period)) ?>
            <?php if ($star->epoch) { ?><small class="text-muted">· epocha JD <?= number_format($star->epoch, 4, ',', '') ?></small><?php } ?>
        </dd>
    <?php } ?>
    <dt class="<?= $dtClass ?>">Koordináták</dt>
    <dd class="<?= $ddClass ?>"><?= VariableStar::formatRa($star->ra) ?> <?= VariableStar::formatDec($star->dec) ?></dd>
    <dt class="<?= $dtClass ?>">Mérések</dt>
    <dd class="<?= $ddClass ?>">
        <?= count($values) ?> érték, <?= count($limits) ?> felső határ<?php
        if (count($measurements) > count($values) + count($limits)) { ?>,
            <?= count($measurements) - count($values) - count($limits) ?> nem mérhető (beégett, túl bizonytalan)
        <?php } ?>
        <small class="text-muted">· <?= $nights ?> éjszaka, <?= $uploads ?> feltöltés</small>
    </dd>
    <?php if ($bands) { ?>
        <dt class="<?= $dtClass ?>">Mért tartomány</dt>
        <dd class="<?= $ddClass ?>">
            <?php foreach ($bands as $band => $b) { ?>
                <span class="mr-3"><?= $decimal($b['min'], 2) ?> – <?= $decimal($b['max'], 2) ?> <?= Html::encode($band) ?>
                    <small class="text-muted">(<?= $b['n'] ?>)</small></span>
            <?php } ?>
        </dd>
    <?php } ?>
</dl>
