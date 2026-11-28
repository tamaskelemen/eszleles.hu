<?php

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ListView;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */
?>
<div class="observe-index container">
    <div class="observe-index__head">
        <h1><?= Html::encode($this->title) ?></h1>
        <?php if (Yii::$app->controller->route === 'observe/index') { ?>
            <a class="btn btn-primary btn-lg" href="<?= Url::toRoute('/observe/search') ?>">
                <i class="fa fa-search" aria-hidden="true"></i> Keresés az észlelések között
            </a>
        <?php } ?>
    </div>

    <?= $this->render('_typeNav') ?>

    <?= ListView::widget([
        'dataProvider' => $dataProvider,
        'itemView' => '//_common-items/_listItem',
        'itemOptions' => ['class' => 'obs-cell'],
        'layout' => "{summary}\n<div class=\"obs-grid\">{items}</div>\n{pager}",
        'summary' => '<b>{totalCount, number}</b> észlelés, {begin, number}–{end, number} látható',
        'emptyText' => 'Ebben a kategóriában még nincs észlelés.',
    ]) ?>
</div>
