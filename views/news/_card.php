<?php

use yii\helpers\Html;

/**
 * Shared layout of the big news items (posts, announcements): author, title, text and a big image. Rendered by the
 * views of the types (views/news/types), see NewsType.
 */

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem */
/* @var $action string|null HTML after the name of the author, e.g. "feltöltött egy észlelést" */
/* @var $title string plain text */
/* @var $url array|string|null where the title leads */
/* @var $text string HTML of the text, already encoded */
/* @var $image string|null HTML of the big image */
/* @var $footer string|null HTML under the text, e.g. likes and comments */
/* @var $modifier string|null extra class of the item, e.g. 'news-item--announcement' */

$url = $url ?? null;
$author = $item->user;
?>
<article class="news-item news-item--card <?= Html::encode($modifier ?? '') ?>">
    <header class="news-item__header">
        <?php if ($author !== null) { ?>
            <?= Html::a(Html::img($author->getAvatarUrl(), ['class' => 'avatar', 'alt' => '']), ['/user/profile', 'id' => $author->id], ['tabindex' => -1, 'aria-hidden' => 'true']) ?>
            <div>
                <?= Html::a(Html::encode($author->name), ['/user/profile', 'id' => $author->id], ['class' => 'news-item__author']) ?>
                <?= $action ?? '' ?>
                <p class="news-item__meta"><?= Html::a(Yii::$app->formatter->asTimeAgo($item->published_at), ['/news/view', 'id' => $item->id], ['class' => 'news-item__permalink']) ?></p>
            </div>
        <?php } else { ?>
            <p class="news-item__meta"><?= Html::a(Yii::$app->formatter->asTimeAgo($item->published_at), ['/news/view', 'id' => $item->id], ['class' => 'news-item__permalink']) ?></p>
        <?php } ?>
    </header>

    <h2 class="news-item__title"><?= $url !== null ? Html::a(Html::encode($title), $url) : Html::encode($title) ?></h2>

    <div class="news-item__content"><?= $text ?></div>

    <?php if (!empty($image)) { ?>
        <div class="news-item__image"><?= $image ?></div>
    <?php } ?>

    <?php if (!empty($footer)) { ?>
        <footer class="news-item__footer"><?= $footer ?></footer>
    <?php } ?>
</article>
