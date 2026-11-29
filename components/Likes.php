<?php

namespace app\components;

use app\models\Activity;
use app\models\Like;
use app\models\LikeTarget;
use app\models\Notification;
use Yii;
use yii\db\Query;

/**
 * The like ("Tetszik") button of a target (views/_common-items/_like.php): how many like it and whether the visitor
 * does. Liking and unliking (set()) also notify the owner of the target (one notification per target, "N embernek
 * tetszik...", see Notification::createForLike()) and log the activity.
 *
 * The states of a list are loaded together by load() (one query per kind of target); of() loads a single one when it
 * was not loaded before.
 */
class Likes
{
    /** @var LikeTarget */
    public $target;

    /** @var int how many like it, the owner too */
    public $count = 0;

    /** @var bool whether the visitor likes it */
    public $isLiked = false;

    /** @var Likes[] loaded states, indexed by "<column>:<id>" */
    private static $loaded = [];

    /**
     * @param LikeTarget $target
     */
    public function __construct(LikeTarget $target)
    {
        $this->target = $target;
    }

    /**
     * @return string the column of the likes that points to the target, see Like::TARGETS
     */
    public function getColumn()
    {
        return Like::getColumn($this->target);
    }

    /**
     * Loads the states of the targets for the visitor, one query per kind of target.
     *
     * @param LikeTarget[] $targets
     */
    public static function load(array $targets)
    {
        $viewerId = Yii::$app->user->isGuest ? null : (int)Yii::$app->user->id;
        $byColumn = [];
        foreach ($targets as $target) {
            $likes = new self($target);
            $byColumn[$likes->getColumn()][$target->id] = $likes;
        }

        foreach ($byColumn as $column => $states) {
            $rows = (new Query())
                ->select([$column, 'count' => 'count(*)', 'liked' => 'bool_or(user_id = :viewer)'])
                ->from(Like::tableName())
                ->where([$column => array_keys($states)])
                ->groupBy($column)
                ->addParams([':viewer' => $viewerId ?? 0])
                ->all();

            foreach ($rows as $row) {
                $states[$row[$column]]->count = (int)$row['count'];
                $states[$row[$column]]->isLiked = (bool)$row['liked'];
            }
            foreach ($states as $id => $likes) {
                self::$loaded[$column . ':' . $id] = $likes;
            }
        }
    }

    /**
     * @param LikeTarget $target
     * @return Likes the state of the target for the visitor
     */
    public static function of(LikeTarget $target)
    {
        $key = Like::getColumn($target) . ':' . $target->id;
        if (!isset(self::$loaded[$key])) {
            self::load([$target]);
        }

        return self::$loaded[$key];
    }

    /**
     * Likes or unlikes the target. Sending the same again changes nothing (a double click, two tabs), so the button
     * sends the state it wants, not a toggle.
     *
     * @param int $userId who likes it
     * @param LikeTarget $target
     * @param bool $like true to like it, false to unlike it
     * @return bool whether anything changed
     * @throws \yii\db\Exception
     */
    public static function set($userId, LikeTarget $target, $like)
    {
        $userId = (int)$userId;
        $column = Like::getColumn($target);
        $ownerId = $target->getLikeOwnerId();
        $notifies = $ownerId !== null && (int)$ownerId !== $userId;
        $db = Like::getDb();

        $transaction = $db->beginTransaction();
        try {
            if ($like) {
                $changed = $db->createCommand(
                    "INSERT INTO likes (user_id, $column) VALUES (:user, :target) ON CONFLICT DO NOTHING",
                    [':user' => $userId, ':target' => $target->id]
                )->execute() > 0;
                if ($changed && $notifies) {
                    Notification::createForLike($ownerId, $column, $target->id);
                }
            } else {
                $changed = Like::deleteAll(['user_id' => $userId, $column => $target->id]) > 0;
                if ($changed && $notifies) {
                    Notification::removeForLike($ownerId, $column, $target->id);
                }
            }
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }

        unset(self::$loaded[$column . ':' . $target->id]);

        if ($changed) {
            Activity::log($userId, $like ? Activity::TYPE_LIKE : Activity::TYPE_UNLIKE, null, [$column => $target->id]);
        }

        return $changed;
    }
}
