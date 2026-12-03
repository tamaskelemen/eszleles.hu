<?php

use app\components\discoveries\variable\LightCurve;
use app\models\science\VariableMeasurement;
use app\models\science\VariableStar;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $star VariableStar */
/* @var $measurements VariableMeasurement[] by time */

// the ids are per star: several curves can be open on the list
$id = 'lc' . $star->id;
$limits = array_filter($measurements, function (VariableMeasurement $m) { return $m->upper_limit && $m->magnitude !== null; });
$plotted = array_filter($measurements, function (VariableMeasurement $m) { return $m->jd !== null && $m->magnitude !== null; });
$doubtful = array_filter($plotted, function (VariableMeasurement $m) { return $m->isDoubtful(); });
$estimated = array_filter($plotted, function (VariableMeasurement $m) { return $m->method === VariableMeasurement::METHOD_ESTIMATED; });
$plottedBands = array_unique(array_map(function (VariableMeasurement $m) { return $m->band; }, $plotted));
sort($plottedBands);

$canFold = LightCurve::canFold($star, $measurements);
$timeCurve = new LightCurve($star, $measurements);
$phaseCurve = $canFold ? new LightCurve($star, $measurements, true) : null;
?>
<?php if ($timeCurve->isEmpty()) { ?>
    <div class="alert alert-secondary">Ennek a csillagnak még nincs ábrázolható mérése.</div>
<?php } else { ?>
    <section class="light-curve-box">
        <div class="light-curve-box__controls small">
            <?php if ($canFold) { ?>
                <span class="btn-group btn-group-sm btn-group-toggle mr-3" role="group" aria-label="Vízszintes tengely">
                    <input type="radio" name="<?= $id ?>-axis" id="<?= $id ?>-axis-time" class="light-curve-box__radio" checked>
                    <label for="<?= $id ?>-axis-time" class="btn btn-outline-secondary">Idő</label>
                    <input type="radio" name="<?= $id ?>-axis" id="<?= $id ?>-axis-phase" class="light-curve-box__radio lc-axis-phase">
                    <label for="<?= $id ?>-axis-phase" class="btn btn-outline-secondary">Fázis</label>
                </span>
            <?php } ?>
            <?php if ($limits) { ?>
                <label class="mr-3 mb-0"><input type="checkbox" class="lc-limits" checked> Felső határok (<?= count($limits) ?>)</label>
            <?php } ?>
            <?php if ($doubtful) { ?>
                <label class="mr-3 mb-0"><input type="checkbox" class="lc-doubtful" checked> Kétes értékek (<?= count($doubtful) ?>)</label>
            <?php } ?>
            <?php if ($estimated) { ?>
                <label class="mr-3 mb-0"><input type="checkbox" class="lc-estimated" checked> Becsült értékek (<?= count($estimated) ?>)</label>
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
