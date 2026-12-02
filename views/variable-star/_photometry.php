<?php

use app\models\science\FitsFile;
use app\models\science\VariableMeasurement;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $file FitsFile with phot_status */
/* @var $measurements VariableMeasurement[] of the file */
/* @var $open bool the details are open */

$f = Yii::$app->formatter;
$decimal = function ($value, int $digits) use ($f) {
    return $value === null ? '–' : $f->asDecimal($value, $digits);
};
$details = $file->photometry ?: [];
$flagLabels = VariableMeasurement::getFlagLabels();

// measured values by brightness, then the upper limits, then the ones without a value
usort($measurements, function (VariableMeasurement $a, VariableMeasurement $b) {
    $rank = function (VariableMeasurement $m) {
        return $m->hasValue() ? 0 : ($m->upper_limit ? 1 : 2);
    };
    return [$rank($a), $a->magnitude ?? 99, $a->star->name] <=> [$rank($b), $b->magnitude ?? 99, $b->star->name];
});
$withValue = array_filter($measurements, function (VariableMeasurement $m) { return $m->hasValue(); });
$hidden = array_filter($measurements, function (VariableMeasurement $m) { return !$m->hasValue(); });

$row = function (VariableMeasurement $m) use ($decimal, $flagLabels) {
    $flags = array_map(function ($flag) use ($flagLabels) { return $flagLabels[$flag] ?? $flag; },
        array_diff($m->flags ?: [], ['time_estimated']));
    ob_start(); ?>
    <tr class="<?= $m->isDoubtful() ? 'is-doubtful' : '' ?>">
        <td><?= Html::a(Html::encode($m->star->name), $m->star->getUrl()) ?> <?= Html::a('<i class="fa fa-external-link" aria-hidden="true"></i>', $m->star->getVsxUrl(), ['class' => 'small text-muted', 'title' => 'VSX', 'target' => '_blank', 'rel' => 'noopener']) ?></td>
        <td><?= Html::encode($m->star->var_type ?? '') ?></td>
        <td class="text-right text-nowrap"><strong><?= Html::encode($m->getValueLabel()) ?></strong></td>
        <td class="text-right"><?= $m->snr !== null && $m->snr > 0 ? $decimal($m->snr, 0) : '' ?></td>
        <td class="text-nowrap small text-muted"><?= Html::encode($m->star->getRangeLabel()) ?></td>
        <td class="small"><?= Html::encode(implode(', ', $flags)) ?></td>
    </tr>
    <?php return ob_get_clean();
};
?>
<div class="fits-phot">
    <div class="fits-phot__summary">
        <span class="badge badge-<?= FitsFile::PHOT_STATUS_CLASSES[$file->phot_status] ?? 'secondary' ?>"
              title="<?= $file->phot_status === 'estimated' ? 'A kép nem lineáris: a fényességek a mezőcsillagok sorrendjéből becsültek, a mért értékekkel nem keverhetők.' : '' ?>">
            Fotometria: <?= Html::encode(FitsFile::getPhotStatusLabels()[$file->phot_status] ?? $file->phot_status) ?>
        </span>
        <?php if ($file->phot_band) { ?>
            <span class="small">
                <strong><?= Html::encode($file->phot_band) ?></strong> sáv
                · linearitás: meredekség <?= $decimal($file->linearity_slope, 3) ?> ± <?= $decimal($file->linearity_slope_error, 3) ?>,
                szórás <?= $decimal($file->linearity_scatter, 3) ?> mag
                (<?= (int)$file->comparison_count ?> Gaia összehasonlító)
                <?php if ($file->stretch_inverted) { ?>· Siril nyújtása visszafordítva<?php } ?>
                <?php if (!empty($details['narrowband_filter'])) { ?>
                    · <span class="text-warning" title="Keskenysávú vagy LP (duál sávú) szűrő: a zöld csatorna nem a szokásos TG sáv, a vörös csillagok értéke akár több tized magnitúdóval is eltérhet.">
                        <?= Html::encode($details['narrowband_filter']) ?> szűrő: bizonytalanabb értékek</span>
                <?php } ?>
                <?php if ($file->limiting_mag !== null) { ?>· határfényesség <?= $decimal($file->limiting_mag, 1) ?><?php } ?>
                <?php if ($file->fwhm !== null) { ?>· FWHM <?= $decimal($file->fwhm * $file->pixel_scale, 1) ?>″<?php } ?>
            </span>
        <?php } ?>
    </div>

    <?php if ($measurements) { ?>
        <details class="fits-phot__details" <?= $open ? 'open' : '' ?>>
            <summary>
                <?= count($withValue) ?> változócsillag mérve<?= $hidden ? ', ' . count($hidden) . ' nem látszik vagy nem mérhető' : '' ?>
            </summary>
            <?php if ($file->preview_path && $file->width && $file->height) {
                $w = (int)$file->width;
                $h = (int)$file->height;
                $mark = max((float)$file->aperture * 1.6, $w / 160); ?>
                <figure class="fits-phot__map">
                    <div class="fits-phot__frame">
                    <img src="<?= Url::to(['preview', 'id' => $file->id]) ?>" alt="" loading="lazy">
                    <svg viewBox="0 0 <?= $w ?> <?= $h ?>" preserveAspectRatio="none" aria-hidden="true">
                        <?php foreach ($details['comparisons'] ?? [] as $c) {
                            if (empty($c[6])) {
                                continue;
                            } ?>
                            <circle class="is-comparison" cx="<?= round($c[1] + 0.5, 1) ?>" cy="<?= round($h - $c[2] - 0.5, 1) ?>" r="<?= round($mark * 0.7, 1) ?>">
                                <title>Gaia DR3 <?= Html::encode($c[0]) ?>: V <?= $decimal($c[3], 2) ?></title>
                            </circle>
                        <?php } ?>
                        <?php foreach ($measurements as $m) { ?>
                            <circle class="<?= $m->hasValue() ? 'is-variable' : 'is-hidden' ?>" cx="<?= round($m->x + 0.5, 1) ?>" cy="<?= round($h - $m->y - 0.5, 1) ?>" r="<?= round($mark, 1) ?>">
                                <title><?= Html::encode($m->star->name . ': ' . $m->getValueLabel()) ?></title>
                            </circle>
                        <?php } ?>
                    </svg>
                    </div>
                    <figcaption class="small text-muted">
                        <span class="fits-phot__key is-variable"></span> mért változó
                        <span class="fits-phot__key is-hidden"></span> nem látszik / nem mérhető
                        <span class="fits-phot__key is-comparison"></span> összehasonlító csillag
                    </figcaption>
                </figure>
            <?php } ?>

            <div class="table-responsive">
                <table class="table table-sm fits-phot__table">
                    <thead>
                    <tr>
                        <th>Csillag</th>
                        <th>Típus</th>
                        <th class="text-right"><?= Html::encode($file->phot_band) ?></th>
                        <th class="text-right">S/N</th>
                        <th>VSX tartomány</th>
                        <th>Megjegyzés</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($withValue as $m) {
                        echo $row($m);
                    } ?>
                    </tbody>
                    <?php if ($hidden) { ?>
                        <tbody class="fits-phot__hidden">
                        <?php foreach ($hidden as $m) {
                            echo $row($m);
                        } ?>
                        </tbody>
                    <?php } ?>
                </table>
            </div>
            <p class="small text-muted mb-0">
                Az összehasonlító csillagok fényessége a Gaia DR3 G és BP−RP értékeiből számolt Johnson V.
                A hiba a mért égi zajból és az összehasonlítók szórásából adódik.
                <?php if ($file->phot_status === 'estimated') { ?>
                    <strong>Becsült értékek:</strong> a kép nem lineáris, ezért a fényességek a mezőcsillagokhoz illesztett
                    görbéből származnak; a mért értékekkel nem átlagolhatók.
                <?php } ?>
                <?php if (!$file->mid_time_exact) { ?>
                    Az időpont becsült (stack: a képszámból és az expozícióból).
                <?php } ?>
            </p>
        </details>
    <?php } elseif (in_array($file->phot_status, ['measured', 'estimated'], true)) { ?>
        <div class="small text-muted">A látómezőben nincs ismert változócsillag, amely elég fényes lehet.</div>
    <?php } ?>
</div>
