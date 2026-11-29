<?php

use app\components\news\FeedComments;
use yii\helpers\Html;

/**
 * A post (announcement or blog) as a big card of the feed: the beginning of the text, the image, the like button and
 * the comment box (members) or the number of comments (guests).
 */

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem its subject is the Post, see PostType */
/* @var $action string HTML after the name of the author */
/* @var $modifier string */

/** @var app\models\Post $post */
$post = $item->subject;
$url = $post->getUrl();

$text = '<div class="post-body">' . $post->getExcerpt() . '</div>';
if ($post->isLong()) {
    $text .= '<p>' . Html::a('Tovább olvasom', $url) . '</p>';
}

$image = null;
if ($post->image_path) {
    $image = Html::a(Html::img($post->image_path, [
        'alt' => $post->title,
        'width' => $post->image_width,
        'height' => $post->image_height,
        'loading' => 'lazy',
    ]), $url, ['tabindex' => -1]);
}

$count = $post->getCommentCount();
$box = FeedComments::of($item);
$like = $this->render('//_common-items/_like', ['target' => $post]);
$footer = $box !== null
    ? Html::tag('div', $like, ['class' => 'news-item__actions']) . $this->render('//news/_comments', ['box' => $box])
    : Html::tag('div', $like . Html::a(
        '<i class="fa fa-comment-o" aria-hidden="true"></i> ' . ($count ? $count . ' hozzászólás' : 'Hozzászólok'),
        $url . '#hozzaszolasok'
    ), ['class' => 'news-item__actions']);

echo $this->render('//news/_card', [
    'item' => $item,
    'action' => $action,
    'title' => $post->title,
    'url' => $url,
    'text' => $text,
    'image' => $image,
    'footer' => $footer,
    'modifier' => $modifier,
]);
