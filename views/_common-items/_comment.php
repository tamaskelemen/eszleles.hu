<?php
/** @var $model \app\models\Comment */
/** @var $replyFormId string|null the form opened by the reply button, null if there is no button */
/** @var $canDelete bool|null whether the delete button is shown, admins by default */

use yii\helpers\Html;
use yii\helpers\Url;
$user = $model->user;
?>

<div class="comment-item" id="hozzaszolas-<?= $model->id ?>">
    <?= Html::a(
        $this->render('//_common-items/_avatar', ['user' => $user, 'size' => 'small']),
        Url::toRoute(["/user/profile", "id" => $user->id]),
        ['tabindex' => -1, 'aria-hidden' => 'true']
    ) ?>

    <div class="comment-item__body">
        <p class="comment-byline"><?= Html::a(Html::encode($user->name), Url::toRoute(["/user/profile", "id"=> $user->id])) ?> <?= Yii::$app->formatter->asTimeAgo($model->created_at) ?></p>

        <p><?= nl2br(Html::encode($model->comment)) ?></p>

        <?php if ($replyFormId !== null) { ?>
            <button class="btn btn-outline reply-button" type="button" aria-expanded="false" aria-controls="<?= $replyFormId ?>">
                <i class="fa fa-pencil" aria-hidden="true"></i>
                Válasz
            </button>
        <?php } ?>

        <?php if ($canDelete ?? (!Yii::$app->user->isGuest && Yii::$app->user->identity->isAdmin())) { ?>
            <?= Html::a('<i class="fa fa-trash-o" aria-hidden="true"></i> Törlés', ['/observe/delete-comment', 'id' => $model->id], [
                'class' => 'btn btn-outline-danger comment-delete',
                'data' => [
                    'method' => 'post',
                    'confirm' => $model->parent_id === null
                        ? 'Biztosan törlöd a hozzászólást? A rá adott válaszok is törlődnek.'
                        : 'Biztosan törlöd a választ?',
                ],
            ]) ?>
        <?php } ?>
    </div>
</div>
