<?php

use app\models\science\Job;
use yii\helpers\Html;

/* @var $job Job */
?>
<span class="badge badge-<?= Job::STATUS_CLASSES[$job->status] ?? 'secondary' ?>"><?= Html::encode($job->getStatusLabel()) ?></span>
<?php if ($job->result) { ?>
    <?= $this->render('_result', ['result' => $job->result]) ?>
<?php } ?>
