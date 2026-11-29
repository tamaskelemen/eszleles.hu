<?php

use yii\helpers\Html;

/**
 * The likes of something of the user: "3 embernek tetszik a blogod: <title>", with the latest names under it.
 */

/* @var $this yii\web\View */
/* @var $notification app\models\Notification of TYPE_LIKE */

$target = $notification->getLikeTarget();
[$count, $likers] = $notification->getLikers();

$names = array_map(function ($user) {
    return Html::encode($user->name);
}, $likers);
$others = $count - count($names);
if ($others > 0) {
    $names[] = 'még ' . $others . ' ember';
}
$last = array_pop($names);
$who = $names ? implode(', ', $names) . ' és ' . $last : $last;
?>
<img src="<?= Html::encode($target->getLikePicture()) ?>" alt="" width="64" height="48">
<span>
    <span class="notification__text">
        <i class="fa fa-thumbs-up notification__like" aria-hidden="true"></i>
        <b><?= max($count, 1) ?> embernek</b>
        <?= Html::encode($notification->getTypeName()) ?>
        <b><?= Html::encode($target->getLikeTitle()) ?></b>
    </span>
    <?php if ($who !== null) { ?>
        <span class="notification__comment"><?= $who ?></span>
    <?php } ?>
    <span class="notification__time"><?= strip_tags(Yii::$app->formatter->asTimeAgo($notification->created_at)) ?></span>
</span>
