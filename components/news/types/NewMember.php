<?php

namespace app\components\news\types;

use app\components\news\FeedComments;
use app\components\news\NewsType;
use app\components\news\NewsTypes;
use app\models\NewsItem;
use Yii;

/**
 * A new member arrived: made when the email address is confirmed, so accounts with a fake address are not welcomed.
 * One per user. Members can comment on it (a welcome), the new member is notified.
 */
class NewMember extends NewsType
{
    const KEY = 'new_member';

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
        return 'Új tag';
    }

    /**
     * @inheritdoc
     */
    public function getGroup()
    {
        return NewsTypes::GROUP_COMMUNITY;
    }

    /**
     * @inheritdoc
     */
    public function acceptsComments()
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public function getCommentTitle(NewsItem $item)
    {
        return 'Üdv a fedélzeten!';
    }

    /**
     * @inheritdoc
     */
    public function getCommentNotificationText(NewsItem $item)
    {
        return 'hozzászólt az érkezésedről szóló hírhez:';
    }

    /**
     * Loads the comment boxes.
     *
     * @inheritdoc
     */
    public function prepare(array $items)
    {
        FeedComments::load(array_map(function (NewsItem $item) {
            return [$item, $item];
        }, $items));
    }

    /**
     * @inheritdoc
     */
    public function isShown(NewsItem $item)
    {
        // no welcome for an account that is deactivated since
        return $item->user !== null && !$item->user->isDeactivated();
    }

    /**
     * Called when the email address of the user gets confirmed (User::afterSave()). Nothing happens if the user is
     * welcomed already. A failure is only logged, it must not break the confirmation.
     *
     * @param int $userId
     */
    public static function recordSafely($userId)
    {
        try {
            self::record($userId);
        } catch (\Exception $e) {
            Yii::error($e, __METHOD__);
        }
    }

    /**
     * @param int $userId
     * @param string|null $at when the address is confirmed, null for now
     * @throws \yii\db\Exception if the item can not be saved
     */
    public static function record($userId, $at = null)
    {
        if (NewsItem::find()->andWhere(['type' => self::KEY, 'user_id' => $userId])->exists()) {
            return;
        }

        $at = $at ?? date('Y-m-d H:i:s');
        $item = new NewsItem([
            'type' => self::KEY,
            'user_id' => $userId,
            'subject_type' => 'user',
            'subject_id' => $userId,
            'published_at' => $at,
            'created_at' => $at,
        ]);

        if (!$item->save()) {
            throw new \yii\db\Exception('A hír mentése nem sikerült.', $item->errors);
        }
    }
}
