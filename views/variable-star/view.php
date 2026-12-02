<?php

use app\components\discoveries\variable\VariableStars;
use app\models\science\FitsFile;
use app\models\science\FitsUpload;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $upload FitsUpload */
/* @var $files FitsFile[] */
/* @var $measurements array VariableMeasurement[] by file id */

$topic = new VariableStars();
$f = Yii::$app->formatter;
// the times of the observations are in UT, as astronomers give them
$utc = clone $f;
$utc->timeZone = 'UTC';
$this->title = 'Feltöltés ' . $f->asDatetime($upload->created_at, 'php:Y.m.d. H:i') . ' – ' . $topic->getTitle();
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = ['label' => $topic->getTitle(), 'url' => ['index']];
$this->params['breadcrumbs'][] = 'Feltöltés';

$pending = count(array_filter($files, function (FitsFile $file) { return $file->isPending(); }));
$solved = count(array_filter($files, function (FitsFile $file) { return $file->isSolved(); }));
$photometered = count(array_filter($files, function (FitsFile $file) {
    return in_array($file->phot_status, ['measured', 'estimated'], true);
}));
$decimal = function ($value, int $digits) use ($f) {
    return $value === null ? '–' : $f->asDecimal($value, $digits);
};
$ra = function ($degrees) {
    $hours = $degrees / 15;
    $h = floor($hours);
    $m = floor(($hours - $h) * 60);
    $s = (($hours - $h) * 60 - $m) * 60;
    return sprintf('%02dh %02dm %04.1fs', $h, $m, $s);
};
$dec = function ($degrees) {
    $sign = $degrees < 0 ? '−' : '+';
    $a = abs($degrees);
    $d = floor($a);
    $m = floor(($a - $d) * 60);
    $s = (($a - $d) * 60 - $m) * 60;
    return sprintf('%s%02d° %02d′ %02.0f″', $sign, $d, $m, $s);
};

if ($pending) {
    // reload when the worker gets further
    $statusUrl = Url::to(['status', 'id' => $upload->id]);
    $this->registerJs(<<<JS
(function poll(last) {
    setTimeout(function () {
        fetch('$statusUrl', {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (data) {
            var now = JSON.stringify(data.states);
            if (last !== null && now !== last) {
                window.location.reload();
            } else {
                poll(now);
            }
        }).catch(function () { poll(last); });
    }, 4000);
})(null);
JS);
}
?>
<div class="container discoveries pt-2 pb-5">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1>Feltöltés <?= $f->asDatetime($upload->created_at, 'php:Y.m.d. H:i') ?></h1>
        <?= Html::beginForm(['delete', 'id' => $upload->id], 'post', [
            'onsubmit' => "return confirm('Törlöd ezt a feltöltést az eredményeivel és az előnézetekkel együtt?')"]) ?>
        <button class="btn btn-sm btn-outline-danger" type="submit">Feltöltés törlése</button>
        <?= Html::endForm() ?>
    </div>

    <dl class="row mb-2">
        <dt class="col-sm-3">Feltöltötte</dt>
        <dd class="col-sm-9"><?= Html::encode($upload->user->name ?? '–') ?></dd>
        <dt class="col-sm-3">Célcsillag</dt>
        <dd class="col-sm-9">
            <?= Html::encode($upload->target ?? '–') ?>
            <?php if ($upload->target && $upload->target_ra !== null) { ?>
                <small class="text-muted">(<?= $ra($upload->target_ra) ?> <?= $dec($upload->target_dec) ?>)</small>
            <?php } elseif ($upload->target) { ?>
                <small class="text-muted">(a feldolgozó keresi meg a VSX-ben)</small>
            <?php } ?>
        </dd>
        <?php if ($upload->note) { ?>
            <dt class="col-sm-3">Megjegyzés</dt>
            <dd class="col-sm-9"><?= nl2br(Html::encode($upload->note)) ?></dd>
        <?php } ?>
        <dt class="col-sm-3">Fájlok</dt>
        <dd class="col-sm-9">
            <?= count($files) ?> db, ebből <?= $solved ?> plate solvingolva, <?= $photometered ?> fotometrálva
            <?php if ($pending) { ?>
                · <strong><?= $pending ?> még feldolgozás alatt</strong> <i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i>
            <?php } ?>
        </dd>
    </dl>

    <div class="fits-files">
        <?php foreach ($files as $file) {
            $header = $file->header ?: [];
            $preview = $file->preview_path ? Url::to(['preview', 'id' => $file->id]) : null; ?>
            <div class="fits-file">
                <div class="fits-file__preview">
                    <?php if ($preview) { ?>
                        <a href="<?= $preview ?>" target="_blank" rel="noopener">
                            <img src="<?= Url::to(['preview', 'id' => $file->id, 'meret' => 'kicsi']) ?>" alt="" loading="lazy">
                        </a>
                    <?php } ?>
                </div>
                <div class="fits-file__body">
                    <div class="d-flex justify-content-between flex-wrap">
                        <strong class="fits-file__name"><?= Html::encode($file->original_name) ?></strong>
                        <span>
                            <span class="badge badge-<?= FitsFile::STATUS_CLASSES[$file->status] ?? 'secondary' ?>"><?= Html::encode($file->getStatusLabel()) ?></span>
                            <?php if ($file->lastJob) { ?>
                                <?= Html::a('feladat #' . $file->lastJob->id, ['/science/job', 'id' => $file->lastJob->id], ['class' => 'small text-muted']) ?>
                            <?php } ?>
                        </span>
                    </div>
                    <?php if ($file->message) { ?>
                        <div class="small <?= $file->status === FitsFile::STATUS_FAILED ? 'text-danger' : 'text-warning' ?>"><?= Html::encode($file->message) ?></div>
                    <?php } ?>
                    <?php if ($file->status === FitsFile::STATUS_UPLOADING) { ?>
                        <div class="small text-muted">
                            <?= $f->asShortSize($file->received_bytes, 1) ?> / <?= $f->asShortSize($file->size_bytes, 1) ?> megérkezett
                        </div>
                    <?php } ?>

                    <?php if ($file->data_kind) { ?>
                        <dl class="fits-file__facts">
                            <dt>Idő (UT)</dt>
                            <dd>
                                <?= $file->mid_time ? $utc->asDatetime($file->mid_time, 'php:Y.m.d. H:i:s') : '–' ?>
                                <?php if ($file->mid_time) { ?>
                                    <small class="text-muted"><?= $file->mid_time_exact ? 'az expozíció közepe' : 'becsült közép (stack)' ?></small>
                                <?php } ?>
                            </dd>
                            <dt>Expozíció</dt>
                            <dd>
                                <?= $file->stack_count ? $file->stack_count . ' × ' : '' ?><?= $decimal($file->exposure, 1) ?> s
                            </dd>
                            <dt>Eszköz</dt>
                            <dd>
                                <?= Html::encode(implode(' · ', array_filter([$file->instrument, $file->telescope,
                                    $file->filter ? $file->filter . ' szűrő' : null])) ?: '–') ?>
                            </dd>
                            <dt>Kép</dt>
                            <dd>
                                <?= Html::encode(FitsFile::getDataKindLabels()[$file->data_kind] ?? $file->data_kind) ?>,
                                <?= $file->width ?>×<?= $file->height ?> px<?= $file->binning > 1 ? ' (2×2 összevonva)' : '' ?>
                                <?php if (!empty($header['HISTORY'])) { ?>
                                    <small class="d-block text-muted" title="<?= Html::encode(implode("\n", $header['HISTORY'])) ?>">
                                        feldolgozva: <?= Html::encode(implode(' · ', array_slice($header['HISTORY'], 0, 4))) ?>
                                    </small>
                                <?php } ?>
                            </dd>
                            <?php if ($file->isSolved()) { ?>
                                <dt>Középpont</dt>
                                <dd><?= $ra($file->ra) ?> <?= $dec($file->dec) ?></dd>
                                <dt>Látómező</dt>
                                <dd>
                                    <?= $decimal($file->field_width * 60, 1) ?>′ × <?= $decimal($file->field_height * 60, 1) ?>′,
                                    <?= $decimal($file->pixel_scale, 2) ?>″/px
                                    <?php if ($file->header_scale) { ?>
                                        <small class="text-muted">(fejléc: <?= $decimal($file->header_scale, 2) ?>″/px)</small>
                                    <?php } ?>
                                </dd>
                                <dt>Irány</dt>
                                <dd>
                                    a kép teteje <?= $decimal($file->orientation, 1) ?>° (északtól kelet felé)<?= $file->mirrored ? ', tükrözött' : '' ?>
                                </dd>
                                <dt>Plate solving</dt>
                                <dd><?= Html::encode(FitsFile::getSolveHintLabels()[$file->solve_hint] ?? $file->solve_hint) ?></dd>
                            <?php } elseif ($file->header_ra !== null) { ?>
                                <dt>Fejléc pozíció</dt>
                                <dd><?= $ra($file->header_ra) ?> <?= $dec($file->header_dec) ?></dd>
                            <?php } ?>
                        </dl>
                    <?php } ?>
                    <?php if ($file->phot_status) { ?>
                        <?= $this->render('_photometry', ['file' => $file, 'measurements' => $measurements[$file->id] ?? [],
                            'open' => count($files) <= 3]) ?>
                    <?php } ?>
                </div>
            </div>
        <?php } ?>
    </div>
</div>
