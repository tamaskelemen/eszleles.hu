<?php

use app\models\science\Job;
use app\models\science\LogEntry;
use app\models\science\Worker;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $counts int[] jobs by status */
/* @var $queuedByReason int[] */
/* @var $last24h array */
/* @var $avgMs float|null of the latest jobs */
/* @var $total int deep sky images */
/* @var $results array */
/* @var $workers Worker[] */
/* @var $running Job[] */
/* @var $uploads Job[] */
/* @var $recent Job[] */
/* @var $log LogEntry[] */
/* @var $previews string[] */
/* @var $observations array[] */

$this->title = 'Tudomány';
$refresh = (bool)Yii::$app->request->get('frissites');
if ($refresh) {
    $this->registerMetaTag(['http-equiv' => 'refresh', 'content' => '15']);
}

$queued = (int)($counts[Job::STATUS_QUEUED] ?? 0);
$solved = (int)$results['solved'];
$failed = (int)$results['failed'];
$missing = max(0, $total - $solved - $failed);
$percent = function ($n) use ($total) {
    return $total ? round($n * 100 / $total, 1) : 0;
};
$f = Yii::$app->formatter;

$jobTable = function (array $jobs) use ($previews, $observations, $f) {
    ob_start(); ?>
    <table class="table table-sm science-table">
        <tbody>
        <?php foreach ($jobs as $job) { ?>
            <tr>
                <td><?= $this->render('_image', ['imageId' => $job->image_id, 'previews' => $previews, 'observations' => $observations, 'job' => $job]) ?></td>
                <td>
                    <?= $this->render('_status', ['job' => $job]) ?>
                    <small class="d-block text-muted"><?= $f->asRelativeTime($job->finished_at ?: $job->started_at ?: $job->created_at) ?></small>
                </td>
                <td class="text-nowrap"><?= $this->render('_duration', ['ms' => $job->duration_ms]) ?></td>
                <td><?= $job->plateSolution ? $this->render('_hint', ['solution' => $job->plateSolution]) : '' ?></td>
                <td class="text-right"><?= Html::a('#' . $job->id, ['/science/job', 'id' => $job->id]) ?></td>
            </tr>
        <?php } ?>
        <?php if (!$jobs) { ?>
            <tr><td class="text-muted">Még nincs.</td></tr>
        <?php } ?>
        </tbody>
    </table>
    <?php return ob_get_clean();
};
?>
<div class="science container pt-4">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1><?= Html::encode($this->title) ?></h1>
        <div>
            <?= Html::a($refresh ? 'Automatikus frissítés: be' : 'Automatikus frissítés: ki',
                $refresh ? ['/science/index'] : ['/science/index', 'frissites' => 1],
                ['class' => 'btn btn-sm ' . ($refresh ? 'btn-primary' : 'btn-outline-secondary')]) ?>
        </div>
    </div>
    <p class="text-muted">
        Plate solving a mélyég-képeken (astrometry.net). A feladatokat a szerveren futó Python-feldolgozó végzi, lásd
        <code>README-tudomany.md</code>.
    </p>

    <?= $this->render('_nav') ?>

    <div class="row">
        <div class="col-lg-4 mb-3">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5">Feldolgozók</h2>
                    <?php if (!$workers) { ?>
                        <p class="text-danger mb-0">Még egy feldolgozó sem jelentkezett be. Fut a <code>science</code> konténer?</p>
                    <?php } ?>
                    <?php foreach ($workers as $worker) { ?>
                        <div class="mb-2">
                            <span class="badge badge-<?= $worker->getStateClass() ?>"><?= Html::encode($worker->getStateLabel()) ?></span>
                            <strong><?= Html::encode($worker->name) ?></strong>
                            <small class="text-muted">verzió <?= Html::encode($worker->version) ?></small>
                            <small class="d-block text-muted">
                                elindult <?= $f->asRelativeTime($worker->started_at) ?>,
                                utoljára jelentkezett <?= $f->asRelativeTime($worker->last_seen_at) ?>
                                <?php if ($worker->isAlive() && $worker->job_id) { ?>
                                    · <?= Html::a('feladat #' . $worker->job_id, ['/science/job', 'id' => $worker->job_id]) ?>
                                <?php } ?>
                            </small>
                        </div>
                    <?php } ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4 mb-3">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5">Sor</h2>
                    <dl class="row mb-0">
                        <dt class="col-7">Várakozik</dt>
                        <dd class="col-5 text-right"><?= Html::a($queued, ['/science/jobs', 'status' => Job::STATUS_QUEUED]) ?></dd>
                        <?php foreach ($queuedByReason as $reason => $count) { ?>
                            <dt class="col-7 font-weight-normal pl-4"><small><?= Html::encode(Job::getReasonLabels()[$reason] ?? $reason) ?></small></dt>
                            <dd class="col-5 text-right"><small><?= $count ?></small></dd>
                        <?php } ?>
                        <dt class="col-7">Fut</dt>
                        <dd class="col-5 text-right"><?= (int)($counts[Job::STATUS_RUNNING] ?? 0) ?></dd>
                        <dt class="col-7">Hibás (feladva)</dt>
                        <dd class="col-5 text-right"><?= Html::a((int)($counts[Job::STATUS_FAILED] ?? 0), ['/science/jobs', 'status' => Job::STATUS_FAILED], ['class' => ($counts[Job::STATUS_FAILED] ?? 0) ? 'text-danger' : '']) ?></dd>
                        <dt class="col-7">Kész az utolsó 24 órában</dt>
                        <dd class="col-5 text-right"><?= (int)$last24h['done'] ?></dd>
                        <dt class="col-7">Átlagos idő</dt>
                        <dd class="col-5 text-right"><?= $this->render('_duration', ['ms' => $avgMs]) ?></dd>
                        <?php if ($queued && $avgMs) { ?>
                            <dt class="col-7">A sor végéig kb.</dt>
                            <dd class="col-5 text-right"><?= $this->render('_duration', ['ms' => $queued * $avgMs]) ?></dd>
                        <?php } ?>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-4 mb-3">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5">Mélyég-képek (<?= $total ?>)</h2>
                    <div class="progress mb-2" style="height: 1.25rem">
                        <div class="progress-bar bg-success" style="width: <?= $percent($solved) ?>%" title="Megoldva"><?= $percent($solved) ?>%</div>
                        <div class="progress-bar bg-warning" style="width: <?= $percent($failed) ?>%" title="Nem sikerült"></div>
                    </div>
                    <dl class="row mb-2">
                        <dt class="col-7">Megoldva</dt>
                        <dd class="col-5 text-right"><?= Html::a($solved, ['/science/results', 'status' => 'solved']) ?></dd>
                        <dt class="col-7">Nem sikerült</dt>
                        <dd class="col-5 text-right"><?= Html::a($failed, ['/science/results', 'status' => 'failed']) ?></dd>
                        <dt class="col-7">Még nincs eredménye</dt>
                        <dd class="col-5 text-right"><?= $missing ?></dd>
                        <dt class="col-7">Objektum a képen</dt>
                        <dd class="col-5 text-right"><?= Html::a((int)$results['hint_in_field'], ['/science/results', 'hint' => 'in']) ?></dd>
                        <dt class="col-7">Objektum nincs a képen</dt>
                        <dd class="col-5 text-right"><?= Html::a((int)$results['hint_not_in_field'], ['/science/results', 'hint' => 'out'], ['class' => $results['hint_not_in_field'] ? 'text-danger' : '']) ?></dd>
                    </dl>
                    <div class="d-flex flex-wrap" style="gap: .5rem">
                        <?= Html::beginForm(['/science/enqueue-missing'], 'post') ?>
                        <button class="btn btn-sm btn-outline-primary" type="submit"
                                title="A még eredmény nélküli képek sorba állítása"
                            <?= $missing ? '' : 'disabled' ?>>Hiányzók sorba</button>
                        <?= Html::endForm() ?>
                        <?= Html::beginForm(['/science/retry-failed'], 'post') ?>
                        <button class="btn btn-sm btn-outline-secondary" type="submit"
                                title="A sikertelen képek újrapróbálása"
                            <?= $failed ? '' : 'disabled' ?>>Sikertelenek újra</button>
                        <?= Html::endForm() ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($running) { ?>
        <h2 class="h5">Most fut</h2>
        <?= $jobTable($running) ?>
    <?php } ?>

    <div class="row">
        <div class="col-lg-6">
            <h2 class="h5">Új feltöltések</h2>
            <?= $jobTable($uploads) ?>
            <p><?= Html::a('Összes új feltöltés', ['/science/jobs', 'reason' => Job::REASON_UPLOAD]) ?></p>
        </div>
        <div class="col-lg-6">
            <h2 class="h5">Legutóbb befejezett</h2>
            <?= $jobTable($recent) ?>
            <p><?= Html::a('Összes feladat', ['/science/jobs']) ?></p>
        </div>
    </div>

    <h2 class="h5">Napló</h2>
    <?= $this->render('_log', ['entries' => $log]) ?>
    <p><?= Html::a('Teljes napló', ['/science/log']) ?></p>
</div>
