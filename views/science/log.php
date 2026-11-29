<?php

use app\models\science\LogEntry;
use yii\helpers\Html;
use yii\widgets\LinkPager;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $level string|null */

$this->title = 'Tudomány – napló';
?>
<div class="science container pt-4">
    <h1>Tudomány</h1>
    <?= $this->render('_nav') ?>

    <p class="text-muted">
        A feldolgozók üzenetei a feladatokon kívül (indulás, leállás, hibák). Egy feladat saját kimenete a feladat
        oldalán van; a konténer teljes kimenete a szerveren: <code>docker compose -f science/docker-compose.yml logs -f</code>.
    </p>

    <div class="mb-3">
        <?php foreach (['' => 'Mind', 'info' => 'info', 'warning' => 'warning', 'error' => 'error'] as $key => $label) { ?>
            <?= Html::a($label, ['/science/log', 'level' => $key ?: null],
                ['class' => 'btn btn-sm ' . ((string)$level === $key ? 'btn-primary' : 'btn-outline-secondary')]) ?>
        <?php } ?>
    </div>

    <?= $this->render('_log', ['entries' => $dataProvider->getModels()]) ?>
    <?= LinkPager::widget(['pagination' => $dataProvider->pagination]) ?>
</div>
