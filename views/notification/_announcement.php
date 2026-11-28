<?php

use yii\helpers\Html;
use yii\helpers\StringHelper;

/* @var $this yii\web\View */
/* @var $notification app\models\Notification about a new announcement */

$post = $notification->post;
?>
<img src="<?= Html::encode($post->getCommentPicture()) ?>" alt="" width="64" height="48">
<span>
    <span class="notification__text">
        <b><?= Html::encode($post->user->name) ?></b>
        <?= $notification->getTypeName() ?>
        <b><?= Html::encode($post->title) ?></b>
    </span>
    <span class="notification__comment"><?= Html::encode(StringHelper::truncate($post->getPlainText(), 80)) ?></span>
    <span class="notification__time"><?= strip_tags(Yii::$app->formatter->asTimeAgo($notification->created_at)) ?></span>
</span>
