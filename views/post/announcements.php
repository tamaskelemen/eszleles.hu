<?php

use app\widgets\InfiniteList;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $list array config of the InfiniteList of the announcements */

$this->title = 'Közlemények';

$this->registerMetaTag(['property' => 'og:url', 'content' => Url::to(['/post/announcements'], true)], 'og:url');
$this->registerMetaTag(['property' => 'og:description', 'content' => 'Az Észlelés.hu hírei és közleményei.'], 'og:description');
?>
<div class="post-announcements container">
    <h1><?= Html::encode($this->title) ?></h1>

    <?= InfiniteList::widget($list) ?>
</div>
