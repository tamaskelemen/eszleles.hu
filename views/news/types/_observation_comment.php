<?php

use yii\helpers\Html;
use yii\helpers\StringHelper;

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem its subject is ['observation' => Observe, 'comments' => Comment[] latest first], see ObservationComment */

/** @var app\models\Observe $observation */
$observation = $item->subject['observation'];
/** @var app\models\Comment[] $comments */
$comments = $item->subject['comments'];
$latest = $comments[0];
$user = $item->user;
$owner = $observation->observer;

$commentUrl = $observation->getViewUrl() . '#hozzaszolas-' . $latest->id;
$text = Html::a(Html::encode($user->name), ['/user/profile', 'id' => $user->id], ['class' => 'news-item__author'])
    . ' hozzászólt '
    . ($owner !== null ? Html::encode($owner->name) . ' észleléséhez: ' : 'egy észleléshez: ')
    . Html::a(Html::encode($observation->object_name), $commentUrl);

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
