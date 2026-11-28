<?php

use yii\helpers\Html;
use yii\widgets\DetailView;

/* @var $this yii\web\View */
/* @var $user app\models\User */
/* @var $searchModel app\models\ActivitySearch */
/* @var $dataProvider yii\data\ActiveDataProvider */

// the admin sees who it is, also if the account is deactivated (the model hides the data elsewhere)
$name = $user->getStoredValue('name');
$email = $user->getStoredValue('email');
$this->title = $name ?: $email;
?>
<div class="admin-user container pt-4">
    <p><?= Html::a('← Teljes napló', ['/admin/index']) ?></p>

    <h1><?= Html::encode($this->title) ?></h1>

    <?php if ($user->isDeactivated()) { ?>
        <div class="alert alert-warning d-flex flex-wrap align-items-center">
            <span class="mr-3">
                A fiók deaktiválva van (<?= Html::encode($user->deactivated_at) ?>): nem tud belépni, mindenhol
                „<?= Html::encode($user->name) ?>” néven jelenik meg, a személyes adatai rejtve vannak.
            </span>
            <?= Html::beginForm(['/admin/reactivate', 'id' => $user->id], 'post', ['class' => 'd-inline']) ?>
                <?= Html::submitButton('Újraaktiválás', [
                    'class' => 'btn btn-sm btn-primary',
                    'data-confirm' => 'Biztosan újraaktiválod a fiókot? A felhasználó újra be tud lépni, és mindenhol a saját nevén jelenik meg.',
                ]) ?>
            <?= Html::endForm() ?>
        </div>
    <?php } ?>

    <?= DetailView::widget([
        'model' => $user,
        'attributes' => [
            [
                'attribute' => 'name',
                'format' => 'raw',
                'value' => Html::a(Html::encode($this->title), ['/user/profile', 'id' => $user->id]),
            ],
            [
                'attribute' => 'email',
                'value' => $email,
            ],
            [
                'label' => 'Email megerősítve',
                'format' => 'raw',
                'value' => $user->isEmailConfirmed()
                    ? Html::encode($user->email_confirmed_at)
                    : 'Nincs megerősítve ' . Html::beginForm(['/admin/confirm-email', 'id' => $user->id], 'post', ['class' => 'd-inline'])
                        . Html::submitButton('Megerősítés kézzel', ['class' => 'btn btn-sm btn-outline-secondary ml-2', 'data-confirm' => 'Biztosan megerősíted az email címet?'])
                        . Html::endForm(),
            ],
            'created_at',
            'last_login',
        ],
    ]) ?>

    <h2>Tevékenységek</h2>

    <?= $this->render('_activities', [
        'searchModel' => $searchModel,
        'dataProvider' => $dataProvider,
        'showUser' => false,
    ]) ?>
</div>
