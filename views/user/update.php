<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $model app\models\User */

$this->title = 'Felhasználói adatok módosítása';
$this->params['breadcrumbs'][] = ['label' => 'Felhasználók', 'url' => ['index']];
$this->params['breadcrumbs'][] = ['label' => $model->name, 'url' => ['profile', 'id' => $model->id]];
$this->params['breadcrumbs'][] = 'Módosítás';
?>
<div class="users-update">
    <div class="container container-narrow">
        <h1><?= Html::encode($this->title) ?></h1>

        <?= $this->render('_form', [
            'model' => $model,
        ]) ?>

        <?php if ($model->canDeactivate()) { ?>
            <section class="account-deactivate">
                <h2>Fiók deaktiválása</h2>
                <p>
                    Ha deaktiválod a fiókodat, többé nem tudsz belépni. Az észleléseid, hozzászólásaid és blogjaid
                    megmaradnak, de mindenhol „<?= Html::encode(\app\models\User::DEACTIVATED_NAME) ?>” néven
                    jelennek meg, alapértelmezett profilképpel. A személyes adataid (név, email cím, bemutatkozás,
                    linkek, profilkép, helyszín) senki számára nem lesznek elérhetők.
                </p>
                <?= Html::a('Fiók deaktiválása', ['deactivate'], [
                    'class' => 'btn btn-outline-danger',
                    'data' => [
                        'method' => 'post',
                        'confirm' => 'Biztosan deaktiválod a fiókodat? Ezután nem tudsz belépni.',
                    ],
                ]) ?>
            </section>
        <?php } ?>
    </div>

</div>
