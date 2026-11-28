<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem see NewMember */

$user = $item->user;

echo $this->render('//news/_compact', [
    'item' => $item,
    'user' => $user,
    'text' => Html::a(Html::encode($user->name), ['/user/profile', 'id' => $user->id], ['class' => 'news-item__author'])
        . ' most landolt nálunk. Üdv a fedélzeten! <span aria-hidden="true">🚀</span>',
    'modifier' => 'news-item--welcome',
]);
