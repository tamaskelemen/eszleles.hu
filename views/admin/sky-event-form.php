<?php

use app\components\news\SkyEventNews;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

/* @var $this yii\web\View */
/* @var $model app\models\SkyEvent */

$this->title = $model->isNewRecord ? 'Új égi esemény' : 'Égi esemény: ' . $model->title;
?>
<div class="admin-sky-event container pt-4">
    <p><?= Html::a('← Vissza a listához', ['/admin/sky-events']) ?></p>

    <h1><?= Html::encode($this->title) ?></h1>

    <div class="row">
        <div class="col-lg-8 col-12">
            <?php $form = ActiveForm::begin(['options' => ['enctype' => 'multipart/form-data']]); ?>

            <?= $form->field($model, 'title')->textInput(['maxlength' => true, 'placeholder' => 'pl. A Szaturnusz fedése']) ?>

            <?= $form->field($model, 'eventAtInput')->input('datetime-local')
                ->hint('Az előzetes az esemény napján reggel ' . SkyEventNews::WARNING_HOUR . ' órakor jelenik meg (ha az esemény korábban van, előző nap); ha ez már elmúlt, a mentéskor.') ?>

            <?= $form->field($model, 'description')->textarea(['rows' => 6])
                ->hint('Mit, mikor, merre, mivel érdemes nézni. Az előzetesben az első 160 karakter látszik.') ?>

            <?= $form->field($model, 'link_url')->textInput(['maxlength' => true, 'placeholder' => 'https://']) ?>

            <?php if ($model->image_path) { ?>
                <p><?= Html::img($model->image_path, ['alt' => '', 'style' => 'max-width: 100%; max-height: 16rem;']) ?></p>
                <?= $form->field($model, 'removeImage')->checkbox() ?>
            <?php } ?>

            <?= $form->field($model, 'imageFile')->fileInput(['accept' => 'image/jpeg,image/png,image/gif'])
                ->hint('Nem kötelező. Legfeljebb ' . app\models\SkyEvent::IMAGE_SIZE . ' pixelesre kicsinyítjük.') ?>

            <?= Html::submitButton('Mentés', ['class' => 'btn btn-primary']) ?>

            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
