<?php

use yii\helpers\Html;

/**
 * One news item on its own page (/hirek/<id>), where the time of the item leads.
 */

/* @var $this yii\web\View */
/* @var $source app\components\feed\NewsSource */
/* @var $item app\models\NewsItem */

$this->title = 'Hírek';
$this->registerJsFile('/js/feed-comments.js?v=' . filemtime(Yii::getAlias('@webroot/js/feed-comments.js')), ['depends' => 'app\assets\AppAsset']);
?>
<div class="container news-page">
    <h1 class="sr-only"><?= Html::encode($this->title) ?></h1>

    <p><?= Html::a('<i class="fa fa-arrow-left" aria-hidden="true"></i> Összes hír', ['/news/index']) ?></p>

    <div class="news-feed">
        <div class="news-feed__item"><?= $source->renderItem($this, $item) ?></div>
    </div>
</div>
