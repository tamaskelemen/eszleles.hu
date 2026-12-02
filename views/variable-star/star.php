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

$values = array_filter($measurements, function (VariableMeasurement $m) { return $m->hasValue(); });
$limits = array_filter($measurements, function (VariableMeasurement $m) { return $m->upper_limit && $m->magnitude !== null; });
$plotted = array_filter($measurements, function (VariableMeasurement $m) { return $m->jd !== null && $m->magnitude !== null; });
$doubtful = array_filter($plotted, function (VariableMeasurement $m) { return $m->isDoubtful(); });
$estimated = array_filter($plotted, function (VariableMeasurement $m) { return $m->method === VariableMeasurement::METHOD_ESTIMATED; });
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
$plottedBands = array_unique(array_map(function (VariableMeasurement $m) { return $m->band; }, $plotted));
sort($plottedBands);

$canFold = LightCurve::canFold($star, $measurements);
$timeCurve = new LightCurve($star, $measurements);
$phaseCurve = $canFold ? new LightCurve($star, $measurements, true) : null;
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

    <dl class="row mb-3">
        <dt class="col-sm-3">Típus (VSX)</dt>
        <dd class="col-sm-9"><?= Html::encode($star->var_type ?: '–') ?></dd>
        <dt class="col-sm-3">Fényesség (VSX)</dt>
        <dd class="col-sm-9"><?= Html::encode($star->getRangeLabel()) ?></dd>
        <?php if ($star->period) { ?>
            <dt class="col-sm-3">Periódus (VSX)</dt>
            <dd class="col-sm-9">
                <?= Html::encode(LightCurve::formatPeriod($star->period)) ?>
                <?php if ($star->epoch) { ?><small class="text-muted">· epocha JD <?= $jd($star->epoch, 4) ?></small><?php } ?>
            </dd>
        <?php } ?>
        <dt class="col-sm-3">Koordináták</dt>
        <dd class="col-sm-9"><?= VariableStar::formatRa($star->ra) ?> <?= VariableStar::formatDec($star->dec) ?></dd>
        <dt class="col-sm-3">Mérések</dt>
        <dd class="col-sm-9">
            <?= count($values) ?> érték, <?= count($limits) ?> felső határ
            <?php if (count($measurements) > count($values) + count($limits)) { ?>
                , <?= count($measurements) - count($values) - count($limits) ?> nem mérhető (beégett, túl bizonytalan)
            <?php } ?>
            <small class="text-muted">· <?= $nights ?> éjszaka, <?= $uploads ?> feltöltés</small>
        </dd>
        <?php if ($bands) { ?>
            <dt class="col-sm-3">Mért tartomány</dt>
            <dd class="col-sm-9">
                <?php foreach ($bands as $band => $b) { ?>
                    <span class="mr-3"><?= $decimal($b['min'], 2) ?> – <?= $decimal($b['max'], 2) ?> <?= Html::encode($band) ?>
                        <small class="text-muted">(<?= $b['n'] ?>)</small></span>
                <?php } ?>
            </dd>
        <?php } ?>
    </dl>

    <?php if ($timeCurve->isEmpty()) { ?>
        <div class="alert alert-secondary">Ennek a csillagnak még nincs ábrázolható mérése.</div>
    <?php } else { ?>
        <section class="light-curve-box">
            <div class="light-curve-box__controls small">
                <?php if ($canFold) { ?>
                    <span class="btn-group btn-group-sm btn-group-toggle mr-3" role="group" aria-label="Vízszintes tengely">
                        <input type="radio" name="lc-axis" id="lc-axis-time" class="light-curve-box__radio" checked>
                        <label for="lc-axis-time" class="btn btn-outline-secondary">Idő</label>
                        <input type="radio" name="lc-axis" id="lc-axis-phase" class="light-curve-box__radio">
                        <label for="lc-axis-phase" class="btn btn-outline-secondary">Fázis</label>
                    </span>
                <?php } ?>
                <?php if ($limits) { ?>
                    <label class="mr-3 mb-0"><input type="checkbox" id="lc-limits" checked> Felső határok (<?= count($limits) ?>)</label>
                <?php } ?>
                <?php if ($doubtful) { ?>
                    <label class="mr-3 mb-0"><input type="checkbox" id="lc-doubtful" checked> Kétes értékek (<?= count($doubtful) ?>)</label>
                <?php } ?>
                <?php if ($estimated) { ?>
                    <label class="mr-3 mb-0"><input type="checkbox" id="lc-estimated" checked> Becsült értékek (<?= count($estimated) ?>)</label>
                <?php } ?>
            </div>

            <div class="light-curve-box__time"><?= $this->render('_light-curve', ['curve' => $timeCurve]) ?></div>
            <?php if ($phaseCurve) { ?>
                <div class="light-curve-box__phase"><?= $this->render('_light-curve', ['curve' => $phaseCurve]) ?></div>
            <?php } ?>

            <p class="light-curve-box__legend small text-muted mb-0">
                <?php foreach ($plottedBands as $band) { ?>
                    <span class="light-curve-box__key" style="color: <?= LightCurve::BAND_COLORS[$band] ?? LightCurve::BAND_DEFAULT ?>">●</span> <?= Html::encode($band) ?>
                <?php } ?>
                <span class="ml-3">● mért</span>
                <?php if ($estimated) { ?><span class="ml-2">○ becsült</span><?php } ?>
                <?php if ($limits) { ?><span class="ml-2">▽ felső határ (ennél halványabb)</span><?php } ?>
                <?php if ($doubtful) { ?><span class="ml-2 light-curve-box__faded">● kétes</span><?php } ?>
                <?php if ($timeCurve->getVsxRange()) { ?><span class="ml-2"><span class="light-curve-box__range"></span> VSX tartomány</span><?php } ?>
                <br>
                A fényesebb van fent. Egy pontra mutatva a részletei látszanak, kattintva a feltöltése nyílik meg.
                <?php if ($phaseCurve) { ?>
                    <span class="light-curve-box__phase-note">
                        A fázis a VSX periódusával számolt<?= $phaseCurve->epochGuessed
                            ? ', a VSX-ben nincs epocha, ezért a 0 fázis az első mérés' : ' (0 fázis: a VSX epochája)' ?>;
                        két ciklus látszik.
                    </span>
                <?php } ?>
                <?php if (array_filter($measurements, function (VariableMeasurement $m) { return in_array('time_estimated', $m->flags ?: [], true); })) { ?>
                    A stackek időpontja becsült (a képszámból és az expozícióból).
                <?php } ?>
            </p>
        </section>
    <?php } ?>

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
