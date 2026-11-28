<?php

namespace app\components\news\types;

use app\components\news\NewsType;
use app\components\news\NewsTypes;
use app\models\Comment;
use app\models\NewsItem;
use app\models\Post;
use Yii;

/**
 * Someone commented under a post. Personal like ObservationComment: only the followers of the commenter will see it,
 * so nobody does until following is built (phase 6). Grouped per user and post, the ids are in payload
 * `comment_ids`, the author of the post in `owner_id`. Comments under internal announcements are members only.
 */
class PostComment extends NewsType
{
    const KEY = 'post_comment';

    /**
     * @inheritdoc
     */
    public function getKey()
    {
        return self::KEY;
    }

    /**
     * @inheritdoc
     */
    public function getLabel()
    {
        return 'Hozzászólás bloghoz, közleményhez';
    }

    /**
     * @inheritdoc
     */
    public function getGroup()
    {
        return NewsTypes::GROUP_COMMUNITY;
    }

    /**
     * Fills the subject with ['post' => Post, 'comments' => Comment[] still there, latest first].
     *
     * @inheritdoc
     */
    public function prepare(array $items)
    {
        $commentIds = [];
        $postIds = [];
        foreach ($items as $item) {
            $commentIds = array_merge($commentIds, $item->getPayloadValue('comment_ids', []));
            $postIds[] = $item->subject_id;
        }

        $comments = Comment::find()->andWhere(['id' => array_unique($commentIds)])->indexBy('id')->all();
        $posts = Post::find()->andWhere(['id' => array_unique($postIds)])->with('user')->indexBy('id')->all();

        foreach ($items as $item) {
            $itemComments = [];
            foreach (array_reverse($item->getPayloadValue('comment_ids', [])) as $id) {
                if (isset($comments[$id])) {
                    $itemComments[] = $comments[$id];
                }
            }
            $item->subject = [
                'post' => $posts[$item->subject_id] ?? null,
                'comments' => $itemComments,
            ];
        }
    }

    /**
     * @inheritdoc
     */
    public function isShown(NewsItem $item)
    {
        return $item->subject['post'] !== null && $item->subject['comments'] && $item->user !== null;
    }

    /**
     * Called after a comment is saved on the site. A failure is only logged, it must not break the comment.
     *
     * @param Comment $comment
     * @param string|null $at see NewsType::recordGrouped()
     */
    public static function record(Comment $comment, $at = null)
    {
        try {
            $post = $comment->post_id !== null ? Post::findOne($comment->post_id) : null;
            if ($post === null || $comment->user_id === null) {
                return;
            }

            if ($at === null) {
                NewMember::recordIfFirst($comment->user_id);
            }

            self::recordGrouped([
                'type' => self::KEY,
                'user_id' => $comment->user_id,
                'subject_type' => 'post',
                'subject_id' => $post->id,
                'is_personal' => true,
                'members_only' => !$post->is_public,
                'payload' => ['owner_id' => $post->user_id],
            ], ['type', 'user_id', 'subject_type', 'subject_id'], 'comment_ids', $comment->id, $at);
        } catch (\Exception $e) {
            Yii::error($e, __METHOD__);
        }
    }
}
