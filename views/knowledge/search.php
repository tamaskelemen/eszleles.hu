<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $q string */
/* @var $results app\models\KnowledgeArticle[] */

$this->title = 'Keresés a Tudástárban: ' . $q;
$this->params['breadcrumbs'][] = ['label' => 'Tudástár', 'url' => ['/knowledge/index']];
$this->params['breadcrumbs'][] = 'Keresés';
$this->registerMetaTag(['name' => 'robots', 'content' => 'noindex'], 'robots');
?>
<div class="container knowledge pt-2 pb-5">
    <h1>Keresés a Tudástárban</h1>

    <?= $this->render('_search', ['q' => $q]) ?>

    <?php if ($results === []) { ?>
        <p class="text-muted">Nincs találat erre: „<?= Html::encode($q) ?>”.</p>
    <?php } else { ?>
        <p class="text-muted"><?= count($results) ?> találat</p>
        <ul class="knowledge-results">
            <?php foreach ($results as $article) { ?>
                <li>
                    <h2 class="h5"><?= Html::a(Html::encode($article->title), $article->getUrl()) ?></h2>
                    <small class="text-muted"><?= Html::encode($article->category->title) ?></small>
                    <p><?= Html::encode($article->getDescription()) ?></p>
                </li>
            <?php } ?>
        </ul>
    <?php } ?>
</div>
