<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;

/* @var $this yii\web\View */
/* @var $category app\models\KnowledgeCategory */

$this->title = $category->isNewRecord ? 'Új kategória' : 'Kategória módosítása';
$this->params['breadcrumbs'][] = ['label' => 'Tudástár', 'url' => ['/knowledge/index']];
$this->params['breadcrumbs'][] = ['label' => 'Kategóriák', 'url' => ['/knowledge/categories']];
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="container knowledge pt-2 pb-5">
    <h1><?= Html::encode($this->title) ?></h1>

    <div class="row">
        <div class="col-lg-8 col-12">
            <?php $form = ActiveForm::begin(); ?>

            <?= $form->field($category, 'title')->textInput(['maxlength' => true])
                ->hint($category->isNewRecord ? 'A címből lesz a kategória webcíme.' : 'Ha a címet módosítod, a kategória webcíme is változik.') ?>
            <?= $form->field($category, 'description')->textarea(['rows' => 3])->hint('Nem kötelező.') ?>
            <?= $form->field($category, 'sort')->input('number')->hint('Kisebb szám előrébb kerül.') ?>

            <div class="form-group">
                <?= Html::submitButton('Mentés', ['class' => 'btn btn-primary']) ?>
                <?= Html::a('Mégse', ['/knowledge/categories'], ['class' => 'btn btn-outline']) ?>
            </div>

            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
