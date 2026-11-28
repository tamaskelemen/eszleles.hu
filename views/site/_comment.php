<?php
/** @var $model \app\models\Comment */
/** @var $index int
 */

use yii\helpers\Html;
use yii\helpers\Url;
$user = $model->user;
$target = $model->getTarget();
?>
<div class="comment-row">
    <a class="comment-row__img" href="<?= Html::encode($model->getUrl()) ?>">
        <img src="<?= Html::encode($target->getCommentPicture()) ?>" alt="<?= Html::encode($target->getCommentTitle()) ?>" width="300" height="200" loading="lazy">
    </a>
    <div>
        <p class="comment-byline"><?= Html::a(Html::encode($user->name), Url::toRoute(["/user/profile", "id"=> $user->id])) ?> <?= Yii::$app->formatter->asTimeAgo($model->created_at) ?></p>
        <p><?= nl2br(Html::encode($model->comment)) ?></p>
    </div>
</div>
