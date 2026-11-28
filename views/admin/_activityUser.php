<?php

use yii\helpers\Html;

/**
 * A user in the activity log: the stored name and email, also of a deactivated account (the admin must see who it is).
 */

/* @var $this yii\web\View */
/* @var $user app\models\User|null */

if ($user === null) {
    return;
}

$name = $user->getStoredValue('name');
$email = $user->getStoredValue('email');

echo Html::a(Html::encode($name ?: $email), ['/admin/user', 'id' => $user->id])
    . ($user->isDeactivated() ? ' <span class="badge badge-secondary">deaktivált</span>' : '')
    . '<br><small class="text-muted">' . Html::encode($email) . '</small>';
