<?php

namespace app\components\news\types;

use app\components\Badges;
use app\components\Likes;
use app\components\news\FeedComments;
use app\components\news\NewsType;
use app\components\news\NewsTypes;
use app\models\NewsItem;
use app\models\UserBadge;
use Yii;
use yii\db\Expression;

/**
 * Someone earned badges. The badges of a user within NewsType::GROUP_HOURS make one item. BadgeSync deletes and
 * stores badges again, so they are kept by "<category> <threshold>" in payload `badges`, not by id; a badge lost
 * since is simply left out. A badge is in the feed only once, even if it is lost and earned again. Members can
 * comment on the item (congratulations) and like it (one like for the whole group), its earner is notified.
 */
class BadgeEarned extends NewsType
{
    const KEY = 'badge_earned';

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
        return 'Új jelvény';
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
    public function acceptsLikes()
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public function getLikeNotificationText(NewsItem $item)
    {
        if ($item->subject === null) {
            $this->prepare([$item]);
        }

        return count($item->subject ?: []) > 1 ? 'tetszenek az új jelvényeid:' : 'tetszik az új jelvényed:';
    }

    /**
     * @inheritdoc
     */
    public function getCommentTitle(NewsItem $item)
    {
        if ($item->subject === null) {
            $this->prepare([$item]);
        }

        $titles = array_map(function (UserBadge $badge) {
            return $badge->title;
        }, $item->subject ?: []);

        return $titles ? implode(', ', $titles) : $this->getLabel();
    }

    /**
     * @inheritdoc
     */
    public function getCommentNotificationText(NewsItem $item)
    {
        return 'hozzászólt az új jelvényedhez:';
    }

    /**
     * Fills the subject with the badges still there, latest first, and loads the comment boxes and the likes.
     *
     * @inheritdoc
     */
    public function prepare(array $items)
    {
        $userIds = array_unique(array_map(function (NewsItem $item) {
            return $item->user_id;
        }, $items));

        // a category can be gone, e.g. an observing program is removed
        $categories = Badges::getCategories();
        $badges = [];
        foreach (UserBadge::find()->andWhere(['user_id' => $userIds])->all() as $badge) {
            if (isset($categories[$badge->category])) {
                $badges[$badge->user_id][self::buildKey($badge)] = $badge;
            }
        }

        foreach ($items as $item) {
            $item->subject = [];
            foreach (array_reverse($item->getPayloadValue('badges', [])) as $key) {
                if (isset($badges[$item->user_id][$key])) {
                    $item->subject[] = $badges[$item->user_id][$key];
                }
            }
        }

        FeedComments::load(array_map(function (NewsItem $item) {
            return [$item, $item];
        }, $items));
        Likes::load($items);
    }

    /**
     * @inheritdoc
     */
    public function isShown(NewsItem $item)
    {
        return !empty($item->subject) && $item->user !== null;
    }

    /**
     * Called when BadgeSync stores a new badge on the site (not by the commands). A failure is only logged, it must
     * not break the sync.
     *
     * @param UserBadge $badge
     * @param string|null $at see NewsType::recordGrouped()
     */
    public static function record(UserBadge $badge, $at = null)
    {
        try {
            $key = self::buildKey($badge);
            $isInFeed = NewsItem::find()
                ->andWhere(['type' => self::KEY, 'user_id' => $badge->user_id])
                ->andWhere(new Expression("jsonb_exists(payload->'badges', :key)", [':key' => $key]))
                ->exists();
            if ($isInFeed) {
                return;
            }

            self::recordGrouped([
                'type' => self::KEY,
                'user_id' => $badge->user_id,
            ], ['type', 'user_id'], 'badges', $key, $at);
        } catch (\Exception $e) {
            Yii::error($e, __METHOD__);
        }
    }

    /**
     * @param UserBadge $badge
     * @return string
     */
    public static function buildKey(UserBadge $badge)
    {
        return $badge->category . ' ' . $badge->threshold;
    }
}
