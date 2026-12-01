<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $categories app\models\KnowledgeCategory[] with their articles */
/* @var $latest app\models\KnowledgeArticle[] the last updated ones */

$this->title = 'Tudástár';
$this->params['breadcrumbs'][] = $this->title;
$description = 'Amit az észleléshez tudni érdemes: távcsövek, észlelési módszerek, égi objektumok, asztrofotózás.';
$this->registerMetaTag(['name' => 'description', 'content' => $description], 'description');
$this->registerMetaTag(['property' => 'og:description', 'content' => $description], 'og:description');
?>
<div class="container knowledge pt-2 pb-5">
    <h1>Tudástár</h1>
    <p class="lead text-muted"><?= Html::encode($description) ?></p>

    <?= $this->render('_editorBar', ['category' => null]) ?>
    <?= $this->render('_search', ['q' => null]) ?>

    <?php if ($categories === []) { ?>
        <p class="text-muted">Még nincs cikk a Tudástárban.</p>
    <?php } ?>

    <div class="row">
        <div class="col-lg-9">
            <div class="knowledge-categories">
                <?php foreach ($categories as $category) { ?>
                    <section class="knowledge-category-card">
                        <h2 class="h4"><?= Html::a(Html::encode($category->title), $category->getUrl()) ?></h2>
                        <?php if ($category->description) { ?>
                            <p class="text-muted small"><?= Html::encode($category->description) ?></p>
                        <?php } ?>
                        <?php if ($category->articles === []) { ?>
                            <p class="text-muted small mb-0">Még nincs cikk.</p>
                        <?php } else { ?>
                            <ul class="knowledge-list">
                                <?php foreach ($category->articles as $article) { ?>
                                    <li><?= Html::a(Html::encode($article->title), $article->getUrl()) ?></li>
                                <?php } ?>
                            </ul>
                        <?php } ?>
                    </section>
                <?php } ?>
            </div>
        </div>

        <?php if ($latest !== []) { ?>
            <aside class="col-lg-3 knowledge-aside">
                <h2 class="h5">Legutóbb frissült</h2>
                <ul class="knowledge-list">
                    <?php foreach ($latest as $article) { ?>
                        <li>
                            <?= Html::a(Html::encode($article->title), $article->getUrl()) ?>
                            <small class="d-block text-muted"><?= Yii::$app->formatter->asDate($article->updated_at) ?></small>
                        </li>
                    <?php } ?>
                </ul>
            </aside>
        <?php } ?>
    </div>
</div>
