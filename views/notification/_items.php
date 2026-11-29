<?php

use app\models\Notification;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $notifications app\models\Notification[] */
/* @var $hasMore bool */
?>
<?php if (empty($notifications)) { ?>
    <p class="notifications__message">Még nincs értesítésed. Itt jelenik meg, ha valaki hozzászól egy észlelésedhez vagy blogodhoz, válaszol egy hozzászólásodra, ha tetszik valakinek a blogod, ha új jelvényt szerzel, vagy ha új közlemény jelenik meg.</p>
<?php } ?>

<?php foreach ($notifications as $notification) {
    $isUnseen = $notification->seen_at === null;
    $view = [Notification::TYPE_BADGE => '_badge', Notification::TYPE_ANNOUNCEMENT => '_announcement', Notification::TYPE_LIKE => '_like'][$notification->type] ?? '_comment';
    ?>
    <a class="dropdown-item notification <?= $isUnseen ? 'notification--unseen' : '' ?>" href="<?= Html::encode($notification->getUrl()) ?>">
        <?= $this->render($view, ['notification' => $notification]) ?>
        <?php if ($isUnseen) { ?>
            <span class="notification__dot"><span class="sr-only">Olvasatlan</span></span>
        <?php } ?>
    </a>
<?php } ?>

<?php if ($hasMore) { ?>
    <button class="notifications__action" type="button" data-before="<?= end($notifications)->id ?>">Korábbiak</button>
<?php } ?>
