<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;

/**
 * The form of a blog (PostController) or an announcement (AdminController).
 */

/* @var $this yii\web\View */
/* @var $post app\models\Post */
/* @var $cancelUrl array|string */

$this->registerJsFile('/js/rich-editor.js?v=' . filemtime(Yii::getAlias('@webroot/js/rich-editor.js')), ['depends' => 'app\assets\AppAsset']);

$form = ActiveForm::begin(['options' => ['enctype' => 'multipart/form-data', 'class' => 'post-form']]); ?>

    <?= $form->field($post, 'title')->textInput(['maxlength' => true]) ?>

    <?= $form->field($post, 'body')->textarea(['rows' => 12, 'data-rich-editor' => true])
        ->hint('Félkövér, dőlt, lista és link. A beírt vagy bemásolt webcímekből magától link lesz.') ?>

    <?php if ($post->isAnnouncement()) { ?>
        <?= $form->field($post, 'is_public')->checkbox()
            ->hint('Ha nincs bejelölve, belső közlemény: csak a bejelentkezett tagok látják. Az értesítést mindenki megkapja.') ?>
    <?php } ?>

    <?php if ($post->image_path) { ?>
        <p><?= Html::img($post->image_path, ['alt' => '', 'class' => 'post-form__image']) ?></p>
        <?= $form->field($post, 'removeImage')->checkbox() ?>
    <?php } ?>

    <?= $form->field($post, 'imageFile')->fileInput(['accept' => 'image/jpeg,image/png,image/gif,image/webp'])
        ->hint('Nem kötelező. Legfeljebb ' . app\models\Post::IMAGE_SIZE . ' pixelesre kicsinyítjük.') ?>

    <div class="form-group">
        <?= Html::submitButton($post->isNewRecord ? 'Közzététel' : 'Mentés', ['class' => 'btn btn-primary']) ?>
        <?= Html::a('Mégse', $cancelUrl, ['class' => 'btn btn-outline']) ?>
    </div>

<?php ActiveForm::end(); ?>
