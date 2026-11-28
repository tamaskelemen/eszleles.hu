<?php

/* @var $this yii\web\View */
/* @var $form yii\bootstrap4\ActiveForm */
/* @var $model app\models\LoginForm */

use yii\helpers\Html;
use yii\bootstrap4\ActiveForm;
use yii\helpers\Url;

$this->registerMetaTag([
    'name' => 'robots',
    'content' => 'noindex,nofollow']);

$this->title = 'Belépés';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="site-login container container-narrow">
    <h1><?= Html::encode($this->title) ?></h1>

    <p>Kérlek töltsd ki az alábbi mezőket a bejelentkezéshez:</p>
    <div class="panel">
        <div>
            <?php $form = ActiveForm::begin([
                'id' => 'login-form',
                'fieldConfig' => [
                ],
            ]); ?>

            <?= $form->field($model, 'email')->textInput(['autofocus' => true]) ?>

            <?= $form->field($model, 'password')->passwordInput() ?>

            <?= $form->field($model, 'rememberMe')->checkbox() ?>

            <div class="form-group">
                <div class="col-lg-offset-1 col-lg-11">
                    <?= Html::submitButton('Bejelentkezés', ['class' => 'btn btn-primary', 'name' => 'login-button']) ?>
                </div>
            </div>

            <?php ActiveForm::end(); ?>

            <?php if ($model->isUnconfirmed) { ?>
                <div class="alert alert-info">
                    Nem találod a levelet? Nézd meg a spam mappát is, vagy
                    <?= Html::beginForm(['/site/email-resend'], 'post', ['class' => 'd-inline']) ?>
                        <?= Html::submitButton('küldd el újra', ['class' => 'btn btn-link p-0 align-baseline']) ?>
                    <?= Html::endForm() ?>.
                </div>
            <?php } ?>

            <p>
                <?= Html::a("Elfelejtetted a jelszavad?", [Url::toRoute(['/site/lost-password'])]) ?>
            </p>

            <?= $this->render('_social') ?>
        </div>
    </div>

    <p class="text-center mt-3">
        Még nincs fiókod? <?= Html::a('Regisztrálj!', ['/site/signup']) ?>
    </p>
</div>
