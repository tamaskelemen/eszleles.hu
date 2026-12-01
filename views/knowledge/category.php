<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $category app\models\KnowledgeCategory */

$this->title = $category->title . ' – Tudástár';
$this->params['breadcrumbs'][] = ['label' => 'Tudástár', 'url' => ['/knowledge/index']];
$this->params['breadcrumbs'][] = $category->title;
if ($category->description) {
    $this->registerMetaTag(['name' => 'description', 'content' => $category->description], 'description');
    $this->registerMetaTag(['property' => 'og:description', 'content' => $category->description], 'og:description');
}
?>
<div class="container knowledge pt-2 pb-5">
    <h1><?= Html::encode($category->title) ?></h1>
    <?php if ($category->description) { ?>
        <p class="lead text-muted"><?= Html::encode($category->description) ?></p>
    <?php } ?>

    <?= $this->render('_editorBar', ['category' => $category]) ?>

    <?php if ($category->articles === []) { ?>
        <p class="text-muted">Még nincs cikk ebben a kategóriában.</p>
    <?php } else { ?>
        <ul class="knowledge-results">
            <?php foreach ($category->articles as $article) { ?>
                <li>
                    <h2 class="h5"><?= Html::a(Html::encode($article->title), $article->getUrl()) ?></h2>
                    <p><?= Html::encode($article->getDescription()) ?></p>
                </li>
            <?php } ?>
        </ul>
    <?php } ?>
</div>
