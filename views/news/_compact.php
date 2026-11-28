<?php

use yii\helpers\Html;

/**
 * Shared layout of the small news items: a picture and one line. Rendered by the views of the types
 * (views/news/types), see NewsType.
 *
 * When the item is about a member ($user), the picture is their avatar beside the line and the time, and $picture
 * (if any) goes under it.
 */

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem */
/* @var $user app\models\User|null the member the item is about: their avatar is the picture */
/* @var $picture string|null HTML of the picture on the left (under the avatar if $user): a thumbnail, an icon... */
/* @var $text string HTML of the line, already encoded */
/* @var $extra string|null HTML under the time, e.g. a row of thumbnails or a quote */
/* @var $footer string|null HTML under the extra, e.g. the comment box */
/* @var $url array|string|null where $picture leads */
/* @var $modifier string|null extra class of the item, e.g. 'news-item--sky' */

$user = $user ?? null;
$picture = $picture ?? null;
$url = $url ?? null;

$box = function ($content, $url) {
    return Html::tag('div', $url !== null ? Html::a($content, $url, ['tabindex' => -1, 'aria-hidden' => 'true']) : $content, [
        'class' => 'news-item__picture',
    ]);
};
?>
<article class="news-item news-item--compact <?= Html::encode($modifier ?? '') ?>">
    <div class="news-item__side">
        <?php if ($user !== null) { ?>
            <?= $box(Html::img($user->getAvatarUrl(), ['class' => 'avatar', 'alt' => '']), ['/user/profile', 'id' => $user->id]) ?>
        <?php } ?>
        <?= $picture !== null ? $box($picture, $url) : '' ?>
    </div>
    <div class="news-item__body">
        <p class="news-item__text"><?= $text ?></p>
        <p class="news-item__meta"><?= Html::a(Yii::$app->formatter->asTimeAgo($item->published_at), ['/news/view', 'id' => $item->id], ['class' => 'news-item__permalink']) ?></p>
        <?= $extra ?? '' ?>
        <?= $footer ?? '' ?>
    </div>
</article>
