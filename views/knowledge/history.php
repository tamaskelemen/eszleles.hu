<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $article app\models\KnowledgeArticle */
/* @var $revisions app\models\KnowledgeRevision[] latest first, without the text */

$this->title = 'Előzmények: ' . $article->title;
$this->params['breadcrumbs'][] = ['label' => 'Tudástár', 'url' => ['/knowledge/index']];
$this->params['breadcrumbs'][] = ['label' => $article->title, 'url' => $article->getUrl()];
$this->params['breadcrumbs'][] = 'Előzmények';
?>
<div class="container knowledge pt-2 pb-5">
    <h1>Előzmények</h1>
    <p class="lead"><?= Html::a(Html::encode($article->title), $article->getUrl()) ?></p>

    <table class="table table-sm knowledge-history">
        <thead>
            <tr>
                <th>Időpont</th>
                <th>Szerkesztő</th>
                <th>Cím</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($revisions as $i => $revision) { ?>
                <tr>
                    <td><?= Html::a(Yii::$app->formatter->asDatetime($revision->created_at), ['/knowledge/revision', 'id' => $revision->id]) ?></td>
                    <td><?= $revision->user !== null ? Html::encode($revision->user->name) : '' ?></td>
                    <td>
                        <?= Html::encode($revision->title) ?>
                        <?php if ($revision->restoredFrom !== null) { ?>
                            <small class="text-muted d-block">visszaállítva a <?= Yii::$app->formatter->asDatetime($revision->restoredFrom->created_at) ?> változatból</small>
                        <?php } ?>
                    </td>
                    <td class="text-right">
                        <?php if ($i === 0) { ?>
                            <span class="badge badge-secondary">jelenlegi</span>
                        <?php } else { ?>
                            <?= Html::a('Visszaállítás', ['/knowledge/restore', 'id' => $revision->id], [
                                'class' => 'btn btn-sm btn-outline',
                                'data' => ['method' => 'post', 'confirm' => 'Visszaállítod ezt a változatot? A mostani is megmarad az előzmények között.'],
                            ]) ?>
                        <?php } ?>
                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>
