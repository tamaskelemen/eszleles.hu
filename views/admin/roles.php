<?php

use app\models\User;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $staff User[] the moderators and the admins */
/* @var $found User[] the members matching $q */
/* @var $q string */

$this->title = 'Szerepkörök';
/** @var User $me */
$me = Yii::$app->user->getIdentity();

$roleForm = function (User $user) use ($me) {
    if (!$user->canRoleBeChangedBy($me)) {
        return '<span class="text-muted">' . Html::encode($user->getRoleLabel()) . '</span>';
    }

    return Html::beginForm(['/admin/role-update', 'id' => $user->id], 'post', ['class' => 'form-inline'])
        . Html::dropDownList('role', $user->role, User::getRoles(), ['class' => 'form-control form-control-sm mr-2'])
        . Html::submitButton('Mentés', ['class' => 'btn btn-sm btn-primary'])
        . Html::endForm();
};

$rows = function (array $users) use ($roleForm) {
    foreach ($users as $user) { ?>
        <tr>
            <td><?= Html::a(Html::encode($user->name ?: '(névtelen)'), ['/admin/user', 'id' => $user->id]) ?></td>
            <td><?= Html::encode($user->email) ?></td>
            <td><?= $roleForm($user) ?></td>
        </tr>
    <?php }
};
?>
<div class="admin-roles container pt-4">
    <h1><?= Html::encode($this->title) ?></h1>

    <ul class="text-muted">
        <li><strong>Moderátor</strong>: látja a még rejtett részeket (pl. Hírek), azonosíthat és felvehet égi eseményeket.</li>
        <li><strong>Adminisztrátor</strong>: mindent megtehet, a szerepköröket is ő osztja ki.</li>
        <li>A főadminisztrátor szerepköre nem módosítható, és a sajátodat sem változtathatod meg.</li>
    </ul>

    <h2 class="h4 mt-4">Moderátorok és adminisztrátorok</h2>
    <div class="table-responsive">
        <table class="table table-sm table-striped">
            <thead><tr><th>Név</th><th>Email</th><th>Szerepkör</th></tr></thead>
            <tbody><?php $rows($staff) ?></tbody>
        </table>
    </div>

    <h2 class="h4 mt-4">Szerepkör adása</h2>
    <?= Html::beginForm(['/admin/roles'], 'get', ['class' => 'form-inline mb-3']) ?>
        <?= Html::textInput('q', $q, ['class' => 'form-control mr-2', 'placeholder' => 'Név vagy email cím', 'minlength' => 2]) ?>
        <?= Html::submitButton('Keresés', ['class' => 'btn btn-outline-secondary']) ?>
    <?= Html::endForm() ?>

    <?php if ($q !== '') { ?>
        <?php if (empty($found)) { ?>
            <p class="text-muted">Nincs ilyen tag.</p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-sm table-striped">
                    <thead><tr><th>Név</th><th>Email</th><th>Szerepkör</th></tr></thead>
                    <tbody><?php $rows($found) ?></tbody>
                </table>
            </div>
        <?php } ?>
    <?php } ?>
</div>
