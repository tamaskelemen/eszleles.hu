<?php

use app\components\discoveries\variable\LightCurve;
use app\components\discoveries\variable\TransparencyCurve;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $curve TransparencyCurve */

$f = Yii::$app->formatter;
$utc = clone $f;
$utc->timeZone = 'UTC';
$mag = function (float $value) use ($f) {
    return (abs($value) < 0.005 ? '' : ($value < 0 ? '−' : '+')) . $f->asDecimal(abs($value), 2);
};
$time = function (float $jd) use ($utc) {
    return $utc->asDatetime((int)round(LightCurve::toUnix($jd)), 'php:H:i');
};
[$left, $top, $right, $bottom] = $curve->getArea();
[$clearest, $worst] = $curve->getExtremes();
$dips = $curve->getDips();
$series = $curve->getSeries();
?>
<section class="transparency mb-4">
    <h2 class="h5 mb-1">Átlátszóság</h2>
    <p class="small text-muted mb-2">
        Képenként a Gaia összehasonlító csillagokból illesztett nullpont, a legtisztább képhez képest
        (1 s expozícióra számolva). Ha az égbolt párás, felhős, vagy a cél lejjebb kerül, minden csillag halványabb
        lesz, a nullpont csökken. <strong>A változók értékeit ez nem rontja el</strong>: minden kép a saját
        összehasonlítóihoz van kalibrálva. A gyengébb képeken viszont kisebb a határfényesség és nagyobb a hiba.
    </p>

    <svg class="light-curve" viewBox="0 0 <?= TransparencyCurve::WIDTH ?> <?= TransparencyCurve::HEIGHT ?>" role="img"
         aria-label="Az égbolt átlátszósága a feltöltés képein">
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
        <line class="transparency__zero" x1="<?= $left ?>" x2="<?= $right ?>" y1="<?= $curve->getZeroY() ?>" y2="<?= $curve->getZeroY() ?>"/>
        <rect class="light-curve__frame" x="<?= $left ?>" y="<?= $top ?>" width="<?= $right - $left ?>" height="<?= $bottom - $top ?>"/>
        <text class="light-curve__label" x="<?= ($left + $right) / 2 ?>" y="<?= TransparencyCurve::HEIGHT - 4 ?>" text-anchor="middle">Idő (UT)</text>
        <text class="light-curve__label" transform="translate(14 <?= ($top + $bottom) / 2 ?>) rotate(-90)" text-anchor="middle">mag</text>

        <?php foreach ($curve->getLines() as $line) { ?>
            <polyline class="transparency__line" points="<?= implode(' ', array_map(function ($p) { return $p[0] . ',' . $p[1]; }, $line)) ?>"/>
        <?php } ?>
        <?php foreach ($curve->getPoints() as $p) {
            $file = $p['file'];
            $title = $utc->asDatetime((int)round(LightCurve::toUnix($p['jd'])), 'php:Y.m.d. H:i:s') . ' UT · '
                . $mag($p['delta']) . ' mag'
                . ($p['error'] ? ' (± ' . $f->asDecimal($p['error'], 3) . ')' : '')
                . ' · ' . (int)$file->comparison_count . ' összehasonlító'
                . ($file->limiting_mag !== null ? ' · határfényesség ' . $f->asDecimal($file->limiting_mag, 1) : '')
                . (count($series) > 1 ? ' · ' . $p['series'] : '')
                . ($p['dip'] ? ' · ' . $f->asDecimal($p['below'], 2) . ' mag-gal a szomszédai alatt' : '')
                . ' · ' . $file->original_name; ?>
            <a href="#fajl-<?= $file->id ?>" class="light-curve__point <?= $p['dip'] ? 'is-dip' : 'is-value' ?>" style="color: <?= $p['dip'] ? 'var(--lamp)' : $p['color'] ?>">
                <title><?= Html::encode($title) ?></title>
                <?php if ($p['y1'] !== null) { ?>
                    <line class="light-curve__bar" x1="<?= $p['x'] ?>" x2="<?= $p['x'] ?>" y1="<?= $p['y1'] ?>" y2="<?= $p['y2'] ?>"/>
                <?php } ?>
                <circle cx="<?= $p['x'] ?>" cy="<?= $p['y'] ?>" r="<?= $p['dip'] ? 5 : 3.5 ?>"/>
            </a>
        <?php } ?>
    </svg>

    <p class="small mt-1 mb-0">
        A legtisztább kép <?= $time($clearest['jd']) ?>-kor, a leggyengébb <?= $time($worst['jd']) ?>-kor készült:
        <strong><?= $f->asDecimal($curve->getRange(), 2) ?> mag</strong> különbség
        (<?= $f->asPercent(1 - pow(10, -0.4 * $curve->getRange()), 0) ?> fényveszteség).
        <?php if ($dips) { ?>
            <span class="text-warning">
                <?= count($dips) ?> kép hirtelen gyengébb a szomszédainál (felhő?):
                <?= implode(', ', array_map(function ($p) use ($time) {
                    return Html::a($time($p['jd']), '#fajl-' . $p['file']->id);
                }, $dips)) ?>.
            </span>
        <?php } ?>
        <?php if (count($series) > 1) { ?>
            <span class="text-muted">Több kamera vagy sáv: mindegyik a saját legtisztább képéhez viszonyítva
                (<?= Html::encode(implode('; ', $series)) ?>).</span>
        <?php } ?>
        <span class="text-muted">Egy pontra kattintva a fájl adatai nyílnak meg.</span>
    </p>
</section>
