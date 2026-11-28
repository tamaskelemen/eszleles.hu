<?php

use yii\helpers\Html;
use yii\helpers\StringHelper;

/**
 * The comment box under a post or a single upload in the feed, see FeedComments. It is rendered again by
 * NewsController::actionComment() after a comment is sent, and replaces itself.
 */

/* @var $this yii\web\View */
/* @var $box app\components\news\FeedComments */

$url = $box->target->getCommentUrl();
$column = $box->getColumn();
?>
<div class="feed-comments">
    <?php if ($box->count > count($box->latest)) { ?>
        <?= Html::a('Mind a ' . $box->count . ' hozzászólás', $url . '#hozzaszolasok', ['class' => 'feed-comments__all']) ?>
    <?php } ?>

    <?php foreach ($box->latest as $comment) {
        $user = $comment->user; ?>
        <div class="feed-comment">
            <?= Html::a(
                $this->render('//_common-items/_avatar', ['user' => $user, 'size' => 'small']),
                ['/user/profile', 'id' => $user->id],
                ['tabindex' => -1, 'aria-hidden' => 'true']
            ) ?>
            <div class="feed-comment__body">
                <?= Html::a(Html::encode($user->name), ['/user/profile', 'id' => $user->id], ['class' => 'news-item__author']) ?>
                <?= nl2br(Html::encode(StringHelper::truncate($comment->comment, 300))) ?>
                <?= Html::a(Yii::$app->formatter->asTimeAgo($comment->created_at), $url . '#hozzaszolas-' . $comment->id, ['class' => 'feed-comment__time']) ?>
            </div>
        </div>
    <?php } ?>

    <?= Html::beginForm(['/news/comment'], 'post', ['class' => 'feed-comments__form']) ?>
        <?= Html::hiddenInput("CommentForm[$column]", $box->target->id) ?>
        <label class="sr-only" for="feed-comment-<?= $column ?>-<?= $box->target->id ?>">Hozzászólás</label>
        <textarea name="CommentForm[comment]" id="feed-comment-<?= $column ?>-<?= $box->target->id ?>" rows="1"
                  class="form-control feed-comments__input" placeholder="Szólj hozzá valamit..." required></textarea>
        <button type="submit" class="btn btn-primary feed-comments__send" title="Küldés">
            <i class="fa fa-paper-plane" aria-hidden="true"></i><span class="sr-only">Küldés</span>
        </button>
        <p class="feed-comments__error" role="alert" hidden></p>
    <?= Html::endForm() ?>
</div>
