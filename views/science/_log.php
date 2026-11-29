<?php

use app\models\science\LogEntry;
use yii\helpers\Html;

/* @var $entries LogEntry[] */
$f = Yii::$app->formatter;
?>
<table class="table table-sm science-table">
    <tbody>
    <?php foreach ($entries as $entry) { ?>
        <tr>
            <td class="text-nowrap"><small><?= $f->asDatetime($entry->created_at, 'php:Y.m.d. H:i:s') ?></small></td>
            <td><span class="badge badge-<?= LogEntry::LEVEL_CLASSES[$entry->level] ?? 'secondary' ?>"><?= Html::encode($entry->level) ?></span></td>
            <td><small><?= Html::encode($entry->worker) ?></small></td>
            <td class="w-100">
                <pre class="science-log-message mb-0"><?= Html::encode($entry->message) ?></pre>
                <?php if ($entry->job_id) { ?>
                    <?= Html::a('feladat #' . $entry->job_id, ['/science/job', 'id' => $entry->job_id]) ?>
                <?php } ?>
            </td>
        </tr>
    <?php } ?>
    <?php if (!$entries) { ?>
        <tr><td class="text-muted">Üres.</td></tr>
    <?php } ?>
    </tbody>
</table>
