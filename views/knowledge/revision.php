<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $revision app\models\KnowledgeRevision */
/* @var $article app\models\KnowledgeArticle */
/* @var $isCurrent bool whether it is the latest version */

$this->title = 'Korábbi változat: ' . $revision->title;
$this->params['breadcrumbs'][] = ['label' => 'Tudástár', 'url' => ['/knowledge/index']];
$this->params['breadcrumbs'][] = ['label' => $article->title, 'url' => $article->getUrl()];
$this->params['breadcrumbs'][] = ['label' => 'Előzmények', 'url' => ['/knowledge/history', 'id' => $article->id]];
$this->params['breadcrumbs'][] = Yii::$app->formatter->asDatetime($revision->created_at);
$this->registerMetaTag(['name' => 'robots', 'content' => 'noindex'], 'robots');
?>
<div class="container knowledge pt-2 pb-5">
    <div class="alert alert-info knowledge-revision-note">
        <?= $isCurrent ? 'Ez a jelenlegi változat' : 'Ez egy korábbi változat' ?>,
        <?= Yii::$app->formatter->asDatetime($revision->created_at) ?>
        <?php if ($revision->user !== null) { ?>
            · <?= Html::encode($revision->user->name) ?>
        <?php } ?>
        <?php if ($revision->category !== null) { ?>
            · <?= Html::encode($revision->category->title) ?>
        <?php } ?>
        <?php if (!$isCurrent) { ?>
            <?= Html::a('Visszaállítás', ['/knowledge/restore', 'id' => $revision->id], [
                'class' => 'btn btn-sm btn-primary ml-2',
                'data' => ['method' => 'post', 'confirm' => 'Visszaállítod ezt a változatot? A mostani is megmarad az előzmények között.'],
            ]) ?>
        <?php } ?>
    </div>

    <article class="knowledge-article">
        <h1><?= Html::encode($revision->title) ?></h1>
        <?php if ($revision->summary) { ?>
            <p class="lead"><?= Html::encode($revision->summary) ?></p>
        <?php } ?>
        <div class="post-body knowledge-body"><?= $revision->body ?></div>
    </article>
</div>
