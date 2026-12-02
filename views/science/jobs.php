<?php

use app\models\science\Job;
use yii\helpers\Html;
use yii\widgets\LinkPager;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $status string|null */
/* @var $reason string|null */
/* @var $kind string|null */
/* @var $previews string[] */
/* @var $observations array[] */

$this->title = 'Tudomány – feladatok';
$f = Yii::$app->formatter;

$filter = function (string $param, array $labels, $current) use ($status, $reason, $kind) {
    $html = '';
    foreach (['' => 'Mind'] + $labels as $key => $label) {
        $params = array_merge(['status' => $status, 'reason' => $reason, 'kind' => $kind], [$param => $key]);
        $params = array_filter($params, function ($value) {
            return $value !== null && $value !== '';
        });
        $html .= Html::a(Html::encode($label), array_merge(['/science/jobs'], $params), [
            'class' => 'btn btn-sm ' . ((string)$current === (string)$key ? 'btn-primary' : 'btn-outline-secondary'),
        ]) . ' ';
    }
    return $html;
};
?>
<div class="science container pt-4">
    <h1>Tudomány</h1>
    <?= $this->render('_nav') ?>

    <div class="mb-2"><?= $filter('status', Job::getStatusLabels(), $status) ?></div>
    <div class="mb-3"><?= $filter('reason', Job::getReasonLabels(), $reason) ?></div>

    <p class="text-muted"><?= $dataProvider->getTotalCount() ?> feladat</p>

    <div class="table-responsive">
        <table class="table table-sm science-table">
            <thead>
            <tr>
                <th>#</th>
                <th>Kép</th>
                <th>Állapot</th>
                <th>Ok</th>
                <th>Próba</th>
                <th>Sorba állt</th>
                <th>Idő</th>
                <th>Feldolgozó</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($dataProvider->getModels() as $job) { /* @var $job Job */ ?>
                <tr>
                    <td>
                        <?= Html::a('#' . $job->id, ['/science/job', 'id' => $job->id]) ?>
                        <small class="d-block text-muted text-nowrap"><?= Html::encode($job->getKindLabel()) ?><?= $job->skyObject ? ': ' . Html::encode($job->skyObject->name) : '' ?></small>
                    </td>
                    <td><?= $this->render('_image', ['imageId' => $job->image_id, 'previews' => $previews, 'observations' => $observations, 'job' => $job]) ?></td>
                    <td>
                        <?= $this->render('_status', ['job' => $job]) ?>
                        <?php if ($job->error) { ?>
                            <small class="d-block text-danger"><?= Html::encode(mb_strimwidth($job->error, 0, 120, '…')) ?></small>
                        <?php } ?>
                    </td>
                    <td><small><?= Html::encode($job->getReasonLabel()) ?></small></td>
                    <td><?= $job->attempts ?>/<?= $job->max_attempts ?></td>
                    <td class="text-nowrap"><small><?= $f->asDatetime($job->created_at, 'php:Y.m.d. H:i') ?></small></td>
                    <td class="text-nowrap"><?= $this->render('_duration', ['ms' => $job->duration_ms]) ?></td>
                    <td><small><?= Html::encode($job->worker) ?></small></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
    <?= LinkPager::widget(['pagination' => $dataProvider->pagination]) ?>
</div>
