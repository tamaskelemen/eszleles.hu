<?php

use yii\helpers\Html;
use yii\helpers\StringHelper;

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem its subject is ['post' => Post, 'comments' => Comment[] latest first], see PostComment */

/** @var app\models\Post $post */
$post = $item->subject['post'];
/** @var app\models\Comment[] $comments */
$comments = $item->subject['comments'];
$latest = $comments[0];
$user = $item->user;
$author = $post->user;

$text = Html::a(Html::encode($user->name), ['/user/profile', 'id' => $user->id], ['class' => 'news-item__author'])
    . ' hozzászólt '
    . ($post->isAnnouncement() ? 'egy közleményhez: ' : ($author !== null ? Html::encode($author->name) . ' blogjához: ' : 'egy bloghoz: '))
    . Html::a(Html::encode($post->title), $latest->getUrl());

if (count($comments) > 1) {
    $text .= ' (' . count($comments) . ' hozzászólás)';
}

echo $this->render('//news/_compact', [
    'item' => $item,
    'picture' => Html::img($user->getAvatarUrl(), ['class' => 'avatar', 'alt' => '']),
    'url' => ['/user/profile', 'id' => $user->id],
    'text' => $text,
    'extra' => Html::tag('blockquote', Html::encode(StringHelper::truncate($latest->comment, 160)), ['class' => 'news-item__quote']),
]);
