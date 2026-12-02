<?php

use app\models\science\Job;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $job Job */
/* @var $observation array|null */

$this->title = 'Tudomány – feladat #' . $job->id;
$f = Yii::$app->formatter;
$time = function ($value) use ($f) {
    return $value ? $f->asDatetime($value, 'php:Y.m.d. H:i:s') : '–';
};
?>
<div class="science container pt-4">
    <h1>Tudomány</h1>
    <?= $this->render('_nav') ?>

    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h2 class="h4">Feladat #<?= $job->id ?>: <?= Html::encode($job->getKindLabel()) ?> <?= $this->render('_status', ['job' => $job]) ?></h2>
        <div class="d-flex" style="gap: .5rem">
            <?php if ($job->canBeCancelled()) { ?>
                <?= Html::beginForm(['/science/cancel', 'id' => $job->id], 'post') ?>
                <button class="btn btn-sm btn-outline-danger" type="submit">Törlés a sorból</button>
                <?= Html::endForm() ?>
            <?php } ?>
            <?php if ($job->image_id && $job->kind === Job::KIND_GALAXY_MORPHOLOGY && $job->sky_object_id) { ?>
                <?= Html::beginForm(['/galaxy-morphology/remeasure', 'id' => $job->sky_object_id, 'kep' => $job->image_id], 'post') ?>
                <button class="btn btn-sm btn-outline-primary" type="submit">Újramérés</button>
                <?= Html::endForm() ?>
            <?php } elseif ($job->image_id) { ?>
                <?= Html::beginForm(['/science/rerun', 'id' => $job->image_id], 'post') ?>
                <button class="btn btn-sm btn-outline-primary" type="submit">Kép újrafuttatása</button>
                <?= Html::endForm() ?>
            <?php } ?>
        </div>
    </div>

    <dl class="row">
        <dt class="col-sm-3">Kép</dt>
        <dd class="col-sm-9">
            <?php if ($job->image_id) { ?>
                <?= Html::a('kép #' . $job->image_id, ['/science/image', 'id' => $job->image_id]) ?>
                <?php if ($observation) { ?>
                    · <?= Html::a(Html::encode($observation['object_name']), ["/{$observation['type']}/view", 'id' => $observation['id']]) ?>
                    (<?= Html::encode($observation['observer']) ?>)
                    <?php if ($observation['deleted_at']) { ?><span class="badge badge-dark">törölt</span><?php } ?>
                <?php } ?>
            <?php } else { ?>–<?php } ?>
        </dd>
        <?php if ($job->fits_file_id) { ?>
            <dt class="col-sm-3">FITS fájl</dt>
            <dd class="col-sm-9">
                <?= $job->fitsFile
                    ? Html::a(Html::encode($job->fitsFile->original_name), ['/variable-star/view', 'id' => $job->fitsFile->upload_id])
                    : 'törölt feltöltés' ?>
            </dd>
        <?php } ?>
        <?php if ($job->skyObject) { ?>
            <dt class="col-sm-3">Objektum</dt>
            <dd class="col-sm-9">
                <?= $job->kind === Job::KIND_GALAXY_MORPHOLOGY
                    ? Html::a(Html::encode($job->skyObject->name), ['/galaxy-morphology/view', 'id' => $job->sky_object_id])
                    : Html::encode($job->skyObject->name) ?>
            </dd>
        <?php } ?>
        <dt class="col-sm-3">Ok</dt>
        <dd class="col-sm-9">
            <?= Html::encode($job->getReasonLabel()) ?>
            <?php if ($job->requester) { ?>(<?= Html::encode($job->requester->name) ?>)<?php } ?>
            · prioritás <?= $job->priority ?>
        </dd>
        <dt class="col-sm-3">Próbálkozás</dt>
        <dd class="col-sm-9"><?= $job->attempts ?> / <?= $job->max_attempts ?></dd>
        <dt class="col-sm-3">Sorba állt</dt>
        <dd class="col-sm-9"><?= $time($job->created_at) ?></dd>
        <?php if ($job->status === Job::STATUS_QUEUED && strtotime($job->run_after) > time()) { ?>
            <dt class="col-sm-3">Újrapróbálás</dt>
            <dd class="col-sm-9"><?= $time($job->run_after) ?></dd>
        <?php } ?>
        <dt class="col-sm-3">Elindult</dt>
        <dd class="col-sm-9"><?= $time($job->started_at) ?> <?= $job->worker ? '· ' . Html::encode($job->worker) : '' ?></dd>
        <dt class="col-sm-3">Befejeződött</dt>
        <dd class="col-sm-9"><?= $time($job->finished_at) ?> · <?= $this->render('_duration', ['ms' => $job->duration_ms]) ?></dd>
        <?php if ($job->error) { ?>
            <dt class="col-sm-3">Hiba</dt>
            <dd class="col-sm-9 text-danger"><?= Html::encode($job->error) ?></dd>
        <?php } ?>
    </dl>

    <h3 class="h5">Kimenet</h3>
    <?php if ($job->log) { ?>
        <pre class="science-output"><?= Html::encode($job->log) ?></pre>
    <?php } else { ?>
        <p class="text-muted">Még nincs.</p>
    <?php } ?>
</div>
