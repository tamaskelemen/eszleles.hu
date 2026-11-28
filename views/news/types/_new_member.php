<?php

use app\components\news\FeedComments;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem see NewMember */

$user = $item->user;

// members can welcome them right here, see FeedComments
$box = FeedComments::of($item);

echo $this->render('//news/_compact', [
    'item' => $item,
    'user' => $user,
    'text' => Html::a(Html::encode($user->name), ['/user/profile', 'id' => $user->id], ['class' => 'news-item__author'])
        . ' most landolt nálunk. Üdv a fedélzeten! <span aria-hidden="true">🚀</span>',
    'footer' => $box !== null ? $this->render('//news/_comments', ['box' => $box]) : null,
    'modifier' => 'news-item--welcome',
]);
