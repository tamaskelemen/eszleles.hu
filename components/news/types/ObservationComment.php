<?php

namespace app\components\news\types;

use app\components\news\NewsType;
use app\components\news\NewsTypes;
use app\models\Comment;
use app\models\NewsItem;
use app\models\Observe;
use Yii;

/**
 * Someone commented under an observation. Personal: only the followers of the commenter will see it (see
 * NewsItemsQuery::visibleTo()), so nobody does until following is built. The comments of a user under the same
 * observation within NewsType::GROUP_HOURS make one item, the ids are in payload `comment_ids`, the owner of the
 * observation in `owner_id` (they get a notification instead). Deleted comments are simply left out.
 */
class ObservationComment extends NewsType
{
    const KEY = 'observation_comment';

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
        return 'Hozzászólás észleléshez';
    }

    /**
     * @inheritdoc
     */
    public function getGroup()
    {
        return NewsTypes::GROUP_COMMUNITY;
    }

    /**
     * Fills the subject with ['observation' => Observe, 'comments' => Comment[] still there, latest first].
     *
     * @inheritdoc
     */
    public function prepare(array $items)
    {
        $commentIds = [];
        $observationIds = [];
        foreach ($items as $item) {
            $commentIds = array_merge($commentIds, $item->getPayloadValue('comment_ids', []));
            $observationIds[] = $item->subject_id;
        }

        $comments = Comment::find()->andWhere(['id' => array_unique($commentIds)])->indexBy('id')->all();
        $observations = Observe::find()
            ->andWhere(['id' => array_unique($observationIds)])
            ->with('thumbnail', 'observer')
            ->indexBy('id')
            ->all();

        foreach ($items as $item) {
            $itemComments = [];
            foreach (array_reverse($item->getPayloadValue('comment_ids', [])) as $id) {
                if (isset($comments[$id])) {
                    $itemComments[] = $comments[$id];
                }
            }
            $item->subject = [
                'observation' => $observations[$item->subject_id] ?? null,
                'comments' => $itemComments,
            ];
        }
    }

    /**
     * @inheritdoc
     */
    public function isShown(NewsItem $item)
    {
        return $item->subject['observation'] !== null && $item->subject['comments'] && $item->user !== null;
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
            $observation = Observe::findOne($comment->observation_id);
            if ($observation === null || $comment->user_id === null) {
                return;
            }

            if ($at === null) {
                NewMember::recordIfFirst($comment->user_id);
            }

            self::recordGrouped([
                'type' => self::KEY,
                'user_id' => $comment->user_id,
                'subject_type' => 'observation',
                'subject_id' => $observation->id,
                'is_personal' => true,
                'payload' => ['owner_id' => $observation->observer_id],
            ], ['type', 'user_id', 'subject_type', 'subject_id'], 'comment_ids', $comment->id, $at);
        } catch (\Exception $e) {
            Yii::error($e, __METHOD__);
        }
    }
}
