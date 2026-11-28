<?php

use yii\helpers\Html;

/**
 * Shared layout of the small news items: a picture and one line. Rendered by the views of the types
 * (views/news/types), see NewsType.
 */

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem */
/* @var $picture string HTML of the picture on the left: an avatar, a thumbnail, an icon... */
/* @var $text string HTML of the line, already encoded */
/* @var $extra string|null HTML under the line, e.g. a row of thumbnails or a quote */
/* @var $footer string|null HTML under the time, e.g. the comment box */
/* @var $url array|string|null where the picture leads */
/* @var $modifier string|null extra class of the item, e.g. 'news-item--sky' */

$url = $url ?? null;
?>
<article class="news-item news-item--compact <?= empty($footer) ? '' : 'news-item--with-footer' ?> <?= Html::encode($modifier ?? '') ?>">
    <div class="news-item__picture">
        <?= $url !== null ? Html::a($picture, $url, ['tabindex' => -1, 'aria-hidden' => 'true']) : $picture ?>
    </div>
    <div class="news-item__body">
        <p class="news-item__text"><?= $text ?></p>
        <?= $extra ?? '' ?>
        <p class="news-item__meta"><?= Yii::$app->formatter->asTimeAgo($item->published_at) ?></p>
        <?= $footer ?? '' ?>
    </div>
</article>
