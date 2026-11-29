<?php

use app\components\Likes;
use yii\helpers\Html;

/**
 * The like ("Tetszik") button of a target (LikeTarget): an icon and the number of likes, no text. Members press it
 * (web/js/likes.js sends it to LikeController and puts the returned button in its place), guests are led to the login.
 */

/* @var $this yii\web\View */
/* @var $target app\models\LikeTarget */

$likes = Likes::of($target);
$icon = '<i class="fa ' . ($likes->isLiked ? 'fa-thumbs-up' : 'fa-thumbs-o-up') . '" aria-hidden="true"></i>';
$count = Html::tag('span', $likes->count ?: '', ['class' => 'like-button__count']);
$label = $likes->count ? $likes->count . ' embernek tetszik' : 'Tetszik';

if (Yii::$app->user->isGuest) {
    echo Html::a($icon . $count, ['/site/login'], [
        'class' => 'like-button',
        'title' => $label . ' – jelentkezz be, hogy jelölhesd',
        'aria-label' => $label . ' – jelentkezz be, hogy jelölhesd',
    ]);

    return;
}

echo Html::button($icon . $count, [
    'class' => 'like-button' . ($likes->isLiked ? ' like-button--liked' : ''),
    'title' => $likes->isLiked ? 'Már nem tetszik' : 'Tetszik',
    'aria-label' => $label,
    'aria-pressed' => $likes->isLiked ? 'true' : 'false',
    'data' => [
        'like-url' => \yii\helpers\Url::to(['/like/set']),
        'column' => $likes->getColumn(),
        'id' => $target->id,
        'like' => $likes->isLiked ? 0 : 1,
    ],
]);
