<?php

use app\models\KnowledgeCategory;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

/* @var $this yii\web\View */
/* @var $article app\models\KnowledgeArticle */

$this->title = $article->isNewRecord ? 'Új cikk' : 'Cikk módosítása';
$this->params['breadcrumbs'][] = ['label' => 'Tudástár', 'url' => ['/knowledge/index']];
if (!$article->isNewRecord) {
    $this->params['breadcrumbs'][] = ['label' => $article->getOldAttribute('title'), 'url' => $article->getUrl()];
}
$this->params['breadcrumbs'][] = $this->title;

$this->registerJsFile('/js/rich-editor.js?v=' . filemtime(Yii::getAlias('@webroot/js/rich-editor.js')), ['depends' => 'app\assets\AppAsset']);
$categories = ArrayHelper::map(KnowledgeCategory::findOrdered()->all(), 'id', 'title');
?>
<div class="container knowledge pt-2 pb-5">
    <h1><?= Html::encode($this->title) ?></h1>

    <div class="row">
        <div class="col-lg-9 col-12">
            <?php $form = ActiveForm::begin(['options' => ['class' => 'post-form knowledge-form']]); ?>

            <?= $form->field($article, 'title')->textInput(['maxlength' => true]) ?>

            <div class="form-row">
                <div class="col-md-8">
                    <?= $form->field($article, 'category_id')->dropDownList($categories, ['prompt' => '– válassz –']) ?>
                </div>
                <div class="col-md-4">
                    <?= $form->field($article, 'sort')->input('number')->hint('Kisebb szám előrébb kerül.') ?>
                </div>
            </div>

            <?= $form->field($article, 'summary')->textarea(['rows' => 2, 'maxlength' => true])
                ->hint('Nem kötelező. Egy-két mondat a listákba, a keresési találatokba és a megosztásokhoz.') ?>

            <?= $form->field($article, 'body')->textarea(['rows' => 20, 'data-rich-editor' => 'headings'])
                ->hint('A H2 fejezetcímekből tartalomjegyzék lesz. A beírt vagy bemásolt webcímekből magától link lesz; '
                    . 'másik cikkre a címével (pl. /tudastar/12-kollimacio) hivatkozhatsz.') ?>

            <div class="form-group">
                <?= Html::submitButton($article->isNewRecord ? 'Közzététel' : 'Mentés', ['class' => 'btn btn-primary']) ?>
                <?= Html::a('Mégse', $article->isNewRecord ? ['/knowledge/index'] : $article->getUrl(), ['class' => 'btn btn-outline']) ?>
            </div>

            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
