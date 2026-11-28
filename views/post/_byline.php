<?php

use yii\helpers\Html;

/**
 * Author, kind and time of a post.
 */

/* @var $this yii\web\View */
/* @var $post app\models\Post */

$author = $post->user;
?>
<div class="post-byline">
    <?php if ($author !== null) { ?>
        <?= Html::a(
            $this->render('//_common-items/_avatar', ['user' => $author, 'size' => 'small']),
            ['/user/profile', 'id' => $author->id],
            ['tabindex' => -1, 'aria-hidden' => 'true']
        ) ?>
    <?php } ?>
    <div>
        <?php if ($author !== null) { ?>
            <?= Html::a(Html::encode($author->name), ['/user/profile', 'id' => $author->id], ['class' => 'post-byline__author']) ?>
        <?php } ?>
        <p class="post-byline__meta">
            <span class="post-kind post-kind--<?= Html::encode($post->kind) ?><?= $post->is_public ? '' : ' post-kind--internal' ?>"><?= Html::encode($post->getKindName()) ?></span>
            · <?= Yii::$app->formatter->asTimeAgo($post->created_at) ?>
        </p>
    </div>
</div>
