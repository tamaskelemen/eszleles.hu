<?php

use app\models\KnowledgeArticle;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $article app\models\KnowledgeArticle */
/* @var $siblings app\models\KnowledgeArticle[] the articles of the category */

$category = $article->category;
$this->title = $article->title . ' – Tudástár';
$this->params['breadcrumbs'][] = ['label' => 'Tudástár', 'url' => ['/knowledge/index']];
$this->params['breadcrumbs'][] = ['label' => $category->title, 'url' => $category->getUrl()];
$this->params['breadcrumbs'][] = $article->title;

$this->registerMetaTag(['property' => 'og:url', 'content' => $article->getUrl(true)], 'og:url');
$this->registerMetaTag(['property' => 'og:type', 'content' => 'article'], 'og:type');
$this->registerMetaTag(['property' => 'og:description', 'content' => $article->getDescription()], 'og:description');
$this->registerMetaTag(['name' => 'description', 'content' => $article->getDescription()], 'description');

list($body, $toc) = $article->getBodyWithContents();
$visitor = Yii::$app->user->getIdentity();
$updater = $article->updater;
?>
<div class="container knowledge pt-2 pb-5">
    <div class="row">
        <article class="col-lg-8 knowledge-article">
            <header>
                <h1><?= Html::encode($article->title) ?></h1>
                <p class="knowledge-article__meta">
                    Utoljára módosítva: <?= Yii::$app->formatter->asDate($article->updated_at) ?>
                    <?php if ($updater !== null) { ?>
                        · <?= Html::a(Html::encode($updater->name), ['/user/profile', 'id' => $updater->id]) ?>
                    <?php } ?>
                </p>

                <?php if (KnowledgeArticle::canEdit($visitor)) { ?>
                    <div class="knowledge-editor-bar">
                        <?= Html::a('Módosítás', ['/knowledge/update', 'id' => $article->id], ['class' => 'btn btn-outline']) ?>
                        <?= Html::a('Előzmények', ['/knowledge/history', 'id' => $article->id], ['class' => 'btn btn-outline']) ?>
                        <?php if (KnowledgeArticle::canDelete($visitor)) { ?>
                            <?= Html::a('Törlés', ['/knowledge/delete', 'id' => $article->id], [
                                'class' => 'btn btn-outline-danger',
                                'data' => ['method' => 'post', 'confirm' => 'Biztosan törlöd ezt a cikket?'],
                            ]) ?>
                        <?php } ?>
                    </div>
                <?php } ?>
            </header>

            <?php if ($article->summary) { ?>
                <p class="lead"><?= Html::encode($article->summary) ?></p>
            <?php } ?>

            <?php if (count($toc) > 1) { ?>
                <nav class="knowledge-toc" aria-label="Tartalom">
                    <h2 class="h6">Tartalom</h2>
                    <ol>
                        <?php foreach ($toc as $item) { ?>
                            <li><a href="#<?= Html::encode($item['id']) ?>"><?= Html::encode($item['title']) ?></a></li>
                        <?php } ?>
                    </ol>
                </nav>
            <?php } ?>

            <div class="post-body knowledge-body"><?= $body ?></div>
        </article>

        <aside class="col-lg-4 knowledge-aside">
            <h2 class="h5"><?= Html::a(Html::encode($category->title), $category->getUrl()) ?></h2>
            <ul class="knowledge-list">
                <?php foreach ($siblings as $sibling) { ?>
                    <li<?= $sibling->id === $article->id ? ' class="is-current"' : '' ?>>
                        <?= $sibling->id === $article->id
                            ? '<span aria-current="page">' . Html::encode($sibling->title) . '</span>'
                            : Html::a(Html::encode($sibling->title), $sibling->getUrl()) ?>
                    </li>
                <?php } ?>
            </ul>
            <?= $this->render('_search', ['q' => null]) ?>
        </aside>
    </div>
</div>
