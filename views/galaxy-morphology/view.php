<?php

use app\components\discoveries\Discoveries;
use app\components\discoveries\galaxy\Measure;
use app\components\discoveries\galaxy\Measures;
use app\models\science\Analysis;
use app\models\science\PlateSolution;
use app\models\SkyObject;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $object SkyObject */
/* @var $analyses Analysis[] all of them, also the failed ones, the best first */
/* @var $measured Analysis[] the measured ones, the best first */
/* @var $selected Analysis the one on the viewer */
/* @var $best Analysis */
/* @var $consensus array[] by key, see Measures::consensus() */
/* @var $viewerImage string */
/* @var $previews string[] by image id */
/* @var $observations array[] by image id, see Science::observationsOfImages() */
/* @var $details array[] by image id: date, telescope, camera */
/* @var $pending int */

$title = ($object->messier ? "M {$object->messier} · " : '') . $object->name;
$this->title = $title . ' – Galaxismorfológia';
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = ['label' => 'Galaxismorfológia', 'url' => ['/galaxy-morphology/index']];
$this->params['breadcrumbs'][] = $title;

$f = Yii::$app->formatter;
$observation = $observations[$selected->image_id] ?? null;
$detail = $details[$selected->image_id] ?? [];

// the catalog value next to a measure
$catalog = [
    'major_axis' => $object->size,
    'minor_axis' => $object->min_axis,
    'axis_ratio' => $object->size && $object->min_axis ? $object->min_axis / $object->size : null,
    'ellipticity' => $object->size && $object->min_axis ? 1 - $object->min_axis / $object->size : null,
    'position_angle' => $object->position_angle,
];

// the explanation of a measure's name shows at once on hover (Bootstrap tooltip, web/js/common.js), not after the
// delay of a title; focusable for touch screens
$headTip = function (string $text): string {
    return Html::renderTagAttributes(['class' => 'gm-head-tip', 'tabindex' => 0, 'title' => $text,
        'data-toggle' => 'tooltip', 'data-placement' => 'top',
        'data-template' => '<div class="tooltip tooltip--text" role="tooltip"><div class="arrow"></div><div class="tooltip-inner"></div></div>']);
};
$levelBadge = function (?int $level) {
    if ($level === null) {
        return '';
    }
    $labels = Measures::getLevels();
    $classes = [Measure::LEVEL_RELIABLE => 'success', Measure::LEVEL_RELATIVE => 'warning', Measure::LEVEL_CALIBRATED => 'secondary'];

    return Html::tag('span', $level, ['class' => "badge badge-{$classes[$level]} gm-level", 'title' => $labels[$level]]);
};

$observationLabel = function (int $imageId) use ($observations, $details, $f) {
    $o = $observations[$imageId] ?? null;
    $d = $details[$imageId] ?? [];

    return Html::encode(($o['observer'] ?? '?') . ($d['date'] ?? null ? ', ' . $f->asDate($d['date'], 'php:Y.m.d.') : ''));
};

$this->registerJsFile('@web/js/galaxy-viewer.js', ['depends' => [\yii\web\JqueryAsset::class]]);
?>
<div class="container-fluid gm-page pt-2 pb-5">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1 class="mb-1">
            <?= Html::encode($title) ?>
            <?php if ($object->common_name) { ?><small class="text-muted"><?= Html::encode($object->common_name) ?></small><?php } ?>
        </h1>
        <?php if (Discoveries::isAdmin()) { ?>
        <div class="d-flex" style="gap: .5rem">
            <?= Html::beginForm(['/galaxy-morphology/remeasure', 'id' => $object->id, 'kep' => $selected->image_id], 'post') ?>
            <button class="btn btn-sm btn-outline-secondary" type="submit">Ez a kép újramérése</button>
            <?= Html::endForm() ?>
            <?= Html::beginForm(['/galaxy-morphology/remeasure', 'id' => $object->id], 'post') ?>
            <button class="btn btn-sm btn-outline-secondary" type="submit">Minden kép újramérése</button>
            <?= Html::endForm() ?>
        </div>
        <?php } ?>
    </div>
    <p class="text-muted mb-3">
        <?= Html::encode(SkyObject::getTypeName($object->type)) ?>, <?= Html::encode($object->constellation) ?> ·
        katalógus (OpenNGC): <?= $object->size ? number_format($object->size, 2, ',', ' ') . '′' : '–' ?>
        × <?= $object->min_axis ? number_format($object->min_axis, 2, ',', ' ') . '′' : '–' ?>,
        PA <?= $object->position_angle !== null ? $object->position_angle . '°' : '–' ?> ·
        <strong><?= count($measured) ?> mért kép</strong>
        <?php if ($pending) { ?>· <?= $pending ?> mérés a sorban<?php } ?>
    </p>

    <div class="row">
        <div class="col-xl-8 mb-3">
            <?= $this->render('_viewer', ['analysis' => $selected, 'image' => $viewerImage]) ?>
        </div>

        <div class="col-xl-4 mb-3">
            <div class="gm-image-info mb-3">
                <h2 class="h5 mb-1">
                    <?= $selected->id === $best->id ? 'A legjobb kép' : 'A kiválasztott kép' ?>
                    <span class="badge badge-primary gm-score" title="Minőségi pontszám (0–100): felbontás, mélység, jel/zaj, beégés, háttér, lefedettség"><?= $selected->quality_score !== null ? round($selected->quality_score) : '–' ?></span>
                </h2>
                <div>
                    <?php if ($observation) { ?>
                        <?= Html::a(Html::encode($observation['object_name']), ["/{$observation['type']}/view", 'id' => $observation['id']]) ?> ·
                    <?php } ?>
                    <?= $observationLabel($selected->image_id) ?>
                </div>
                <?php if (!empty($detail['telescope']) || !empty($detail['camera'])) { ?>
                    <div class="small text-muted"><?= Html::encode(implode(' · ', array_filter([$detail['telescope'] ?? null, $detail['camera'] ?? null]))) ?></div>
                <?php } ?>
                <?php if ($selected->flags) { ?>
                    <ul class="gm-flags">
                        <?php foreach ($selected->flags as $flag) { ?>
                            <li><span class="badge badge-warning"><?= Html::encode($flag) ?></span> <?= Html::encode($selected->getFlagLabel($flag)) ?></li>
                        <?php } ?>
                    </ul>
                <?php } ?>
                <div class="small text-muted">
                    Mérve <?= $f->asDatetime($selected->analysed_at, 'php:Y.m.d. H:i') ?>, v<?= $selected->pipeline_version ?> ·
                    <?= Html::a('plate solving', ['/science/image', 'id' => $selected->image_id]) ?>
                    <?php if ($selected->job_id) { ?>· <?= Html::a('a mérés kimenete', ['/science/job', 'id' => $selected->job_id]) ?><?php } ?>
                </div>
            </div>

            <ul class="nav nav-tabs gm-tabs" role="tablist">
                <?php $first = true; foreach (Measures::getCategories() as $category => $label) { ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $first ? 'active' : '' ?>" data-toggle="tab" href="#gm-<?= $category ?>" role="tab"><?= Html::encode($label) ?></a>
                    </li>
                <?php $first = false; } ?>
            </ul>
            <div class="tab-content gm-tab-content">
                <?php $first = true; foreach (Measures::getCategories() as $category => $label) { ?>
                    <div class="tab-pane <?= $first ? 'active' : '' ?>" id="gm-<?= $category ?>" role="tabpanel">
                        <?php $measures = Measures::ofCategory($category); ?>
                        <?php if (!$measures) { ?>
                            <p class="text-muted p-2">
                                Hamarosan: radiális fényességprofil, koncentráció, aszimmetria, simaság (CAS), Gini, M20,
                                Sérsic-index. A feldolgozott, nem lineáris képeken ezek relatívak (2. szint).
                            </p>
                        <?php } else { ?>
                            <table class="table table-sm gm-measures">
                                <thead>
                                <tr><th></th><th>Ez a kép</th><th title="Az összes kép súlyozott átlaga ± a képek közötti szórás">Összes kép</th></tr>
                                </thead>
                                <tbody>
                                <?php if ($category === Measure::CATEGORY_MORPHOLOGY && $selected->value('center_ra') !== null) { ?>
                                    <tr>
                                        <th><?= $levelBadge(Measure::LEVEL_RELIABLE) ?> Középpont</th>
                                        <td colspan="2">
                                            <?= PlateSolution::formatRa($selected->value('center_ra')) ?>
                                            <?= PlateSolution::formatDec($selected->value('center_dec')) ?>
                                            <?php if ($selected->error('center_dec') !== null) { ?>
                                                <small class="text-muted">± <?= number_format($selected->error('center_dec') * 3600, 1, ',', ' ') ?>″</small>
                                            <?php } ?>
                                        </td>
                                    </tr>
                                <?php } ?>
                                <?php foreach ($measures as $key => $measure) {
                                    $value = $selected->value($key);
                                    $c = $consensus[$key] ?? null;
                                    if ($value === null && $c === null) {
                                        continue;
                                    } ?>
                                    <tr>
                                        <th>
                                            <?= $levelBadge($measure->level) ?> <span<?= $headTip($measure->help) ?>><?= Html::encode($measure->label) ?></span>
                                        </th>
                                        <td class="text-nowrap">
                                            <?= $measure->format($value) ?>
                                            <small class="text-muted"><?= $measure->formatError($selected->error($key)) ?></small>
                                            <?php if (isset($catalog[$key]) && $catalog[$key] !== null) { ?>
                                                <small class="d-block text-muted">katalógus: <?= $measure->format($catalog[$key]) ?></small>
                                            <?php } ?>
                                        </td>
                                        <td class="text-nowrap">
                                            <?php if ($c) { ?>
                                                <?= $measure->format($c['mean']) ?>
                                                <?php if ($c['scatter'] !== null) { ?>
                                                    <small class="text-muted"><?= $measure->formatError($c['scatter']) ?></small>
                                                <?php } ?>
                                                <small class="d-block text-muted"><?= $c['n'] ?> kép</small>
                                            <?php } ?>
                                        </td>
                                    </tr>
                                <?php } ?>
                                </tbody>
                            </table>
                        <?php } ?>
                    </div>
                <?php $first = false; } ?>
            </div>
            <p class="small text-muted mt-2">
                Szintek: <?= $levelBadge(1) ?> megbízható geometria, <?= $levelBadge(2) ?> a kép mélységétől függ.
                A hibák: a szomszédos izofóták (±25 %) közötti eltérés, legalább egy pixel. Az „összes kép” alakja
                a kép széle által levágott galaxisok nélkül számol.
            </p>
        </div>
    </div>

    <h2 class="h4 mt-3">A képek összevetése</h2>
    <div class="table-responsive">
        <table class="table table-sm table-hover gm-compare">
            <thead>
            <tr>
                <th>Kép</th>
                <th<?= $headTip('Minőségi pontszám') ?>>Pont</th>
                <?php foreach (Measures::COMPARED as $key) { $m = Measures::get($key); ?>
                    <th<?= $headTip($m->help) ?>><?= Html::encode($m->label) ?><?= $m->unit !== '' ? ' <small>(' . Html::encode(trim($m->unit)) . ')</small>' : '' ?></th>
                <?php } ?>
                <th>Jelzések</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($measured as $a) {
                $url = Url::to(['/galaxy-morphology/view', 'id' => $object->id, 'kep' => $a->id]); ?>
                <tr class="<?= $a->id === $selected->id ? 'table-active' : '' ?>" data-href="<?= $url ?>">
                    <td class="text-nowrap">
                        <a href="<?= $url ?>" class="science-image">
                            <img src="<?= Html::encode($previews[$a->image_id] ?? '') ?>" alt="" loading="lazy">
                            <span><?= $observationLabel($a->image_id) ?></span>
                        </a>
                    </td>
                    <td><?= $a->quality_score !== null ? round($a->quality_score) : '–' ?></td>
                    <?php foreach (Measures::COMPARED as $key) { $m = Measures::get($key); ?>
                        <td class="text-nowrap"><?= $m->format($a->value($key), false) ?></td>
                    <?php } ?>
                    <td>
                        <?php foreach ($a->flags ?: [] as $flag) { ?>
                            <span class="badge badge-warning" title="<?= Html::encode($a->getFlagLabel($flag)) ?>"><?= Html::encode($flag) ?></span>
                        <?php } ?>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
            <tfoot>
            <tr>
                <th colspan="2">Összes kép</th>
                <?php foreach (Measures::COMPARED as $key) { $m = Measures::get($key); $c = $consensus[$key] ?? null; ?>
                    <th class="text-nowrap">
                        <?php if ($c) { ?>
                            <?= $m->format($c['mean'], false) ?>
                            <?php if ($c['scatter'] !== null) { ?><small class="d-block text-muted"><?= $m->formatError($c['scatter']) ?></small><?php } ?>
                        <?php } ?>
                    </th>
                <?php } ?>
                <th></th>
            </tr>
            </tfoot>
        </table>
    </div>

    <?php $failed = array_filter($analyses, function (Analysis $a) { return !$a->isMeasured(); }); ?>
    <?php if ($failed) { ?>
        <h3 class="h6 mt-3">Sikertelen mérések</h3>
        <ul class="small">
            <?php foreach ($failed as $a) { ?>
                <li>
                    <?= Html::a('kép #' . $a->image_id, ['/science/image', 'id' => $a->image_id]) ?>
                    (<?= $observationLabel($a->image_id) ?>): <?= Html::encode($a->message) ?>
                    <?php if ($a->job_id) { ?>· <?= Html::a('kimenet', ['/science/job', 'id' => $a->job_id]) ?><?php } ?>
                </li>
            <?php } ?>
        </ul>
    <?php } ?>
</div>
