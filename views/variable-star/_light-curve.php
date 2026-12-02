<?php

use app\components\discoveries\variable\LightCurve;
use app\models\science\VariableMeasurement;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $curve LightCurve */

$f = Yii::$app->formatter;
$utc = clone $f;
$utc->timeZone = 'UTC';
$flagLabels = VariableMeasurement::getFlagLabels();
[$left, $top, $right, $bottom] = $curve->getArea();
$range = $curve->getVsxRange();

$title = function (VariableMeasurement $m) use ($curve, $f, $utc, $flagLabels) {
    $parts = [$utc->asDatetime((int)round(LightCurve::toUnix($m->jd)), 'php:Y.m.d. H:i:s') . ' UT'];
    if ($curve->folded) {
        $parts[] = 'fázis ' . $f->asDecimal($curve->phase($m->jd), 3);
    }
    $parts[] = $m->getValueLabel() . ' ' . $m->band . ($m->method === VariableMeasurement::METHOD_ESTIMATED ? ' (becsült)' : '');
    if ($m->snr !== null && $m->snr > 0 && !$m->upper_limit) {
        $parts[] = 'S/N ' . $f->asDecimal($m->snr, 0);
    }
    $flags = array_map(function ($flag) use ($flagLabels) { return $flagLabels[$flag] ?? $flag; }, $m->flags ?: []);
    if ($flags) {
        $parts[] = implode(', ', $flags);
    }
    return implode(' · ', $parts);
};
?>
<svg class="light-curve" viewBox="0 0 <?= LightCurve::WIDTH ?> <?= LightCurve::HEIGHT ?>" role="img"
     aria-label="<?= Html::encode('Fénygörbe: ' . $curve->getXLabel()) ?>">
    <?php if ($range) { ?>
        <rect class="light-curve__range" x="<?= $left ?>" y="<?= $range['top'] ?>" width="<?= $right - $left ?>"
              height="<?= max(1, $range['bottom'] - $range['top']) ?>"><title><?= Html::encode($range['label']) ?></title></rect>
    <?php } ?>

    <g class="light-curve__grid">
        <?php foreach ($curve->getYTicks() as $tick) { ?>
            <line x1="<?= $left ?>" x2="<?= $right ?>" y1="<?= $tick['px'] ?>" y2="<?= $tick['px'] ?>"/>
            <text class="light-curve__label" x="<?= $left - 6 ?>" y="<?= $tick['px'] + 4 ?>" text-anchor="end"><?= $tick['label'] ?></text>
        <?php } ?>
        <?php foreach ($curve->getXTicks() as $tick) { ?>
            <line x1="<?= $tick['px'] ?>" x2="<?= $tick['px'] ?>" y1="<?= $top ?>" y2="<?= $bottom ?>"/>
            <text class="light-curve__label" x="<?= $tick['px'] ?>" y="<?= $bottom + 16 ?>" text-anchor="middle"><?= Html::encode($tick['label']) ?></text>
        <?php } ?>
    </g>
    <rect class="light-curve__frame" x="<?= $left ?>" y="<?= $top ?>" width="<?= $right - $left ?>" height="<?= $bottom - $top ?>"/>
    <text class="light-curve__label" x="<?= ($left + $right) / 2 ?>" y="<?= LightCurve::HEIGHT - 4 ?>" text-anchor="middle"><?= Html::encode($curve->getXLabel()) ?></text>
    <text class="light-curve__label" transform="translate(14 <?= ($top + $bottom) / 2 ?>) rotate(-90)" text-anchor="middle">magnitúdó</text>

    <?php foreach ($curve->getPoints() as $p) {
        /** @var VariableMeasurement $m */
        $m = $p['measurement'];
        $classes = ['light-curve__point'];
        $classes[] = $p['limit'] ? 'is-limit' : 'is-value';
        if ($p['doubtful']) {
            $classes[] = 'is-doubtful';
        }
        if ($m->method === VariableMeasurement::METHOD_ESTIMATED) {
            $classes[] = 'is-estimated';
        } ?>
        <a href="<?= Url::to(['view', 'id' => $m->file->upload_id]) ?>" class="<?= implode(' ', $classes) ?>" style="color: <?= $p['color'] ?>">
            <title><?= Html::encode($title($m) . ($p['clamped'] ? ' (a tengelyen kívül)' : '')) ?></title>
            <?php if ($p['limit']) { ?>
                <path d="M<?= $p['x'] - 5 ?> <?= $p['y'] - 4 ?>h10l-5 8z"/>
                <path class="light-curve__arrow" d="M<?= $p['x'] ?> <?= $p['y'] + 4 ?>v8m-3 -3l3 3l3 -3"/>
            <?php } else { ?>
                <?php if ($p['y1'] !== null) { ?>
                    <line class="light-curve__bar" x1="<?= $p['x'] ?>" x2="<?= $p['x'] ?>" y1="<?= $p['y1'] ?>" y2="<?= $p['y2'] ?>"/>
                <?php } ?>
                <circle cx="<?= $p['x'] ?>" cy="<?= $p['y'] ?>" r="4"/>
            <?php } ?>
        </a>
    <?php } ?>
</svg>
