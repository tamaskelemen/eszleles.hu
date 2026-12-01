<?php

use app\models\Image;
use app\models\Observe;
use app\models\science\Job;
use app\models\science\PlateSolution;
use yii\helpers\Html;
use yii\helpers\Json;

/* @var $this yii\web\View */
/* @var $image Image */
/* @var $observation Observe|null */
/* @var $solution PlateSolution|null */
/* @var $jobs Job[] */
/* @var $analyses \app\models\science\Analysis[] */
/* @var $preview string */

$this->title = 'Tudomány – kép #' . $image->id;
$f = Yii::$app->formatter;

if ($solution && $solution->isSolved()) {
    // the field drawn on a sky survey, to compare it with the image
    $this->registerJsFile('https://aladin.cds.unistra.fr/AladinLite/api/v3/latest/aladin.js', ['position' => \yii\web\View::POS_END]);
    $hint = $solution->hintSkyObject;
    $this->registerJs('
        (function () {
            var corners = ' . Json::htmlEncode($solution->corners) . ';
            var hint = ' . Json::htmlEncode($hint ? ['name' => $hint->name, 'ra' => $hint->ra, 'dec' => $hint->dec] : null) . ';
            A.init.then(function () {
                var aladin = A.aladin("#science-aladin", {
                    survey: "P/DSS2/color",
                    fov: ' . round(max($solution->field_width, $solution->field_height) * 1.6, 5) . ',
                    target: "' . sprintf('%.6f %+.6f', $solution->ra, $solution->dec) . '",
                    showReticle: false
                });
                var overlay = A.graphicOverlay({color: "#ff4136", lineWidth: 2});
                aladin.addOverlay(overlay);
                overlay.add(A.polygon(corners));
                // the top edge, to see the orientation
                overlay.add(A.polyline([corners[0], corners[1]], {color: "#2ecc40", lineWidth: 4}));
                if (hint) {
                    var catalog = A.catalog({name: "Azonosított objektum", sourceSize: 14, color: "#ffdc00"});
                    aladin.addCatalog(catalog);
                    catalog.addSources([A.marker(hint.ra, hint.dec, {popupTitle: hint.name})]);
                }
            });
        })();
    ', \yii\web\View::POS_END);
}
?>
<div class="science container pt-4">
    <h1>Tudomány</h1>
    <?= $this->render('_nav') ?>

    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h2 class="h4">
            Kép #<?= $image->id ?>
            <?php if ($observation) { ?>
                · <?= Html::a(Html::encode($observation->object_name), $observation->getViewUrl()) ?>
                <?php if ($observation->deleted_at) { ?><span class="badge badge-dark">törölt</span><?php } ?>
            <?php } ?>
        </h2>
        <?= Html::beginForm(['/science/rerun', 'id' => $image->id], 'post') ?>
        <button class="btn btn-sm btn-outline-primary" type="submit">Újrafuttatás</button>
        <?= Html::endForm() ?>
    </div>

    <div class="row">
        <div class="col-lg-6 mb-3">
            <a href="<?= Html::encode($image->path) ?>" target="_blank">
                <img src="<?= Html::encode($image->path) ?>" alt="" class="img-fluid science-preview">
            </a>
            <small class="text-muted">A feltöltött eredeti<?= $solution && $solution->image_width ? ", {$solution->image_width} × {$solution->image_height} px" : '' ?>.</small>
        </div>
        <div class="col-lg-6 mb-3">
            <?php if ($solution && $solution->isSolved()) { ?>
                <div id="science-aladin" class="science-aladin"></div>
                <small class="text-muted">
                    A kép területe a DSS2 felvételén (piros), a kép teteje zöld<?= $solution->hintSkyObject ? ', az azonosított objektum sárga' : '' ?>.
                    <?= Html::a('Megnyitás az Aladinban', $solution->getAladinUrl(), ['target' => '_blank', 'rel' => 'noopener']) ?>
                </small>
            <?php } elseif ($solution) { ?>
                <div class="alert alert-warning">A plate solving nem sikerült, a kimenet a feladatnál látható.</div>
            <?php } else { ?>
                <div class="alert alert-secondary">Még nincs eredmény.</div>
            <?php } ?>
        </div>
    </div>

    <?php if ($solution) { ?>
        <h3 class="h5">Plate solving <?= $this->render('_result', ['result' => $solution->status]) ?></h3>
        <dl class="row">
            <?php if ($solution->isSolved()) { ?>
                <dt class="col-sm-3">Középpont</dt>
                <dd class="col-sm-9">
                    RA <?= PlateSolution::formatRa($solution->ra) ?>, Dec <?= PlateSolution::formatDec($solution->dec) ?>
                    <small class="text-muted">(<?= sprintf('%.5f° %+.5f°', $solution->ra, $solution->dec) ?>, J2000)</small>
                </dd>
                <dt class="col-sm-3">Látómező</dt>
                <dd class="col-sm-9"><?= $solution->getFieldLabel() ?> <small class="text-muted">(sarokig <?= PlateSolution::formatAngle($solution->radius) ?>)</small></dd>
                <dt class="col-sm-3">Lépték</dt>
                <dd class="col-sm-9"><?= number_format($solution->pixel_scale, 3, ',', ' ') ?>″/pixel</dd>
                <dt class="col-sm-3">A kép teteje</dt>
                <dd class="col-sm-9">
                    <?= number_format($solution->orientation, 1, ',', ' ') ?>° (északtól kelet felé)
                    <?= $solution->mirrored ? '<span class="badge badge-warning">tükrözött kép</span>' : '' ?>
                </dd>
                <dt class="col-sm-3">Index</dt>
                <dd class="col-sm-9"><?= Html::encode($solution->index_name ?: '–') ?></dd>
            <?php } ?>
            <dt class="col-sm-3">Azonosított objektum</dt>
            <dd class="col-sm-9">
                <?= $this->render('_hint', ['solution' => $solution]) ?>
                <?php if ($solution->hint_offset !== null) { ?>
                    <small class="text-muted">· <?= PlateSolution::formatAngle($solution->hint_offset / 60) ?> a középponttól</small>
                <?php } ?>
                <small class="text-muted">· <?= $solution->hint_used ? 'a keresés körülötte indult' : 'vak keresés' ?></small>
            </dd>
            <dt class="col-sm-3">Készült</dt>
            <dd class="col-sm-9">
                <?= $f->asDatetime($solution->solved_at, 'php:Y.m.d. H:i:s') ?>
                · <?= $this->render('_duration', ['ms' => $solution->duration_ms]) ?>
                · folyamat v<?= $solution->pipeline_version ?>, astrometry.net <?= Html::encode($solution->solver_version) ?>
                <?php if ($solution->job_id) { ?>· <?= Html::a('feladat #' . $solution->job_id, ['/science/job', 'id' => $solution->job_id]) ?><?php } ?>
            </dd>
        </dl>

        <?php if ($solution->wcs) { ?>
            <details class="mb-3">
                <summary>WCS fejléc</summary>
                <pre class="science-output"><?= Html::encode($solution->wcs) ?></pre>
            </details>
        <?php } ?>
    <?php } ?>

    <?php if ($analyses) { ?>
        <h3 class="h5">Galaxisok a képen</h3>
        <ul>
            <?php foreach ($analyses as $analysis) { /* @var $analysis \app\models\science\Analysis */ ?>
                <li>
                    <?= Html::a(Html::encode($analysis->skyObject->name), ['/galaxy-morphology/view', 'id' => $analysis->sky_object_id, 'kep' => $analysis->id]) ?>:
                    <?= $analysis->isMeasured()
                        ? 'mérve, ' . round($analysis->quality_score) . ' pont'
                        : Html::encode('sikertelen: ' . $analysis->message) ?>
                </li>
            <?php } ?>
        </ul>
    <?php } ?>

    <h3 class="h5">Feladatai</h3>
    <table class="table table-sm science-table">
        <tbody>
        <?php foreach ($jobs as $job) { ?>
            <tr>
                <td><?= Html::a('#' . $job->id, ['/science/job', 'id' => $job->id]) ?></td>
                <td><?= $this->render('_status', ['job' => $job]) ?></td>
                <td><small><?= Html::encode($job->getReasonLabel()) ?></small></td>
                <td class="text-nowrap"><small><?= $f->asDatetime($job->created_at, 'php:Y.m.d. H:i') ?></small></td>
                <td class="text-nowrap"><?= $this->render('_duration', ['ms' => $job->duration_ms]) ?></td>
            </tr>
        <?php } ?>
        <?php if (!$jobs) { ?>
            <tr><td class="text-muted">Még egy sem.</td></tr>
        <?php } ?>
        </tbody>
    </table>
</div>
