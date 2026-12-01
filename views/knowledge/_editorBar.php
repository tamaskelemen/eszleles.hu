<?php

use app\models\KnowledgeArticle;
use yii\helpers\Html;

/**
 * The buttons of the editors (moderators and admins) on the pages of the knowledge base.
 */

/* @var $this yii\web\View */
/* @var $category app\models\KnowledgeCategory|null the new article goes in it */

if (!KnowledgeArticle::canEdit(Yii::$app->user->getIdentity())) {
    return;
}
?>
<div class="knowledge-editor-bar">
    <?= Html::a('<i class="fa fa-plus" aria-hidden="true"></i> Új cikk',
        ['/knowledge/create', 'kategoria' => isset($category) ? $category->id : null], ['class' => 'btn btn-outline']) ?>
    <?= Html::a('Kategóriák', ['/knowledge/categories'], ['class' => 'btn btn-outline']) ?>
</div>
