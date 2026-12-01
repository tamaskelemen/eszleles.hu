<?php

use app\models\Observe;
use yii\helpers\Html;
use yii\helpers\StringHelper;

/**
 * What an activity is about: the observation, the post, the news item, the knowledge base article, the comment (deleted ones too) and the user an admin's action
 * is about.
 */

/* @var $this yii\web\View */
/* @var $model app\models\Activity */

$deleted = ' <span class="badge badge-secondary">törölt</span>';
$lines = [];

if ($model->observation_id !== null) {
    $observation = $model->observation;
    if ($observation === null) {
        $lines[] = '<span class="text-muted">Észlelés (#' . $model->observation_id . ')</span>';
    } else {
        $name = Html::encode($observation->object_name);
        $lines[] = ($observation->isDeleted() ? $name . $deleted : Html::a($name, $observation->getViewUrl()))
            . '<br><small class="text-muted">' . (Observe::getAllTypes()[$observation->type] ?? '') . '</small>';
    }
}

if ($model->post_id !== null) {
    $post = $model->post;
    if ($post === null) {
        $lines[] = '<span class="text-muted">Bejegyzés (#' . $model->post_id . ')</span>';
    } else {
        $title = Html::encode($post->title);
        $lines[] = ($post->isDeleted() ? $title . $deleted : Html::a($title, $post->getUrl()))
            . '<br><small class="text-muted">' . ($post->isAnnouncement() ? 'Közlemény' : 'Blog') . '</small>';
    }
}

if ($model->news_item_id !== null) {
    $item = $model->newsItem;
    $lines[] = $item === null
        ? '<span class="text-muted">Hír (#' . $model->news_item_id . ')</span>'
        : Html::a(Html::encode($item->getCommentTitle()), ['/news/view', 'id' => $item->id])
            . '<br><small class="text-muted">' . Html::encode($item->getNewsType() !== null ? $item->getNewsType()->getLabel() : 'Hír') . '</small>';
}

if ($model->knowledge_article_id !== null) {
    $article = $model->knowledgeArticle;
    if ($article === null) {
        $lines[] = '<span class="text-muted">Tudástár cikk (#' . $model->knowledge_article_id . ')</span>';
    } else {
        $title = Html::encode($article->title);
        $lines[] = ($article->isDeleted() ? $title . $deleted : Html::a($title, $article->getUrl()))
            . '<br><small class="text-muted">Tudástár</small>';
    }
}

if ($model->comment_id !== null && $model->comment !== null) {
    $comment = $model->comment;
    $lines[] = '<small class="text-muted">„' . Html::encode(StringHelper::truncate((string)$comment->comment, 80)) . '”'
        . ($comment->isDeleted() ? $deleted : '') . '</small>';
}

if ($model->target_user_id !== null) {
    $lines[] = '<small class="text-muted">Érintett:</small> ' . $this->render('_activityUser', ['user' => $model->targetUser]);
}

echo implode('<br>', $lines);
