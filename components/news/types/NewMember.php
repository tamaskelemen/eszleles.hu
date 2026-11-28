<?php

namespace app\components\news\types;

use app\components\news\NewsType;
use app\components\news\NewsTypes;
use app\models\Comment;
use app\models\NewsItem;
use app\models\Observe;
use Yii;

/**
 * A new member arrived. It is not made at the signup but at the first upload or comment of the member, so accounts
 * that never do anything (or are fake) are not welcomed. One per user.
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
    public function isShown(NewsItem $item)
    {
        return $item->user !== null;
    }

    /**
     * Called right before the first upload or comment of a user is recorded, so the welcome is right under it in the
     * feed. Nothing happens if it is not the first one or the user is welcomed already. A failure is only logged.
     *
     * @param int $userId
     */
    public static function recordIfFirst($userId)
    {
        try {
            $count = Observe::find()->ofUser($userId)->count() + Comment::find()->andWhere(['user_id' => $userId])->count();
            if ($count <= 1) {
                self::record($userId);
            }
        } catch (\Exception $e) {
            Yii::error($e, __METHOD__);
        }
    }

    /**
     * @param int $userId
     * @param string|null $at when the user did the first thing, null for now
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
