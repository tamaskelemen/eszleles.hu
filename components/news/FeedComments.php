<?php

namespace app\components\news;

use app\models\Comment;
use app\models\CommentTarget;
use app\models\NewsItem;
use app\models\Observe;
use app\models\Post;
use Yii;
use yii\db\Query;

/**
 * The comment box of the feed, under a post, a single observation upload and the items that have comments of their
 * own (NewsType::acceptsComments(): a new member, badges): the number of comments, the
 * latest few and a one-line input (views/news/_comments.php). Members only. The comment is sent to
 * NewsController::actionComment() and saved through CommentForm like any other, so notifications, badges and the
 * news items still work.
 *
 * The comments of the items of a batch are loaded together by load(), called from the NewsType::prepare()
 * methods.
 */
class FeedComments
{
    /** The latest this many comments are shown */
    const LATEST = 2;

    /** @var CommentTarget the thing the comments are under */
    public $target;

    /** @var int all the comments, the replies too */
    public $count = 0;

    /** @var Comment[] the latest ones, oldest first */
    public $latest = [];

    /**
     * @param CommentTarget $target
     */
    public function __construct(CommentTarget $target)
    {
        $this->target = $target;
    }

    /**
     * @return string the column of the comments that points to the target, see Comment::TARGETS
     */
    public function getColumn()
    {
        foreach (Comment::TARGETS as $column => $target) {
            if ($this->target instanceof $target['class']) {
                return $column;
            }
        }

        throw new \LogicException('Not a target of comments: ' . get_class($this->target));
    }

    /**
     * Loads the boxes of the items (NewsItem::$comments) in 2 queries per kind of target. Nothing is loaded for
     * guests, they get no box.
     *
     * @param array $targets [NewsItem, CommentTarget] pairs; an item without a box is left out
     */
    public static function load(array $targets)
    {
        if (Yii::$app->user->isGuest) {
            return;
        }

        $byColumn = [];
        foreach ($targets as [$item, $target]) {
            $item->comments = new self($target);
            $byColumn[$item->comments->getColumn()][$target->id][] = $item->comments;
        }

        foreach ($byColumn as $column => $boxes) {
            $ids = array_keys($boxes);

            $counts = (new Query())
                ->select(['count' => 'count(*)', $column])
                ->from(Comment::tableName())
                ->where([$column => $ids, 'deleted_at' => null])
                ->groupBy($column)
                ->indexBy($column)
                ->column();

            $latest = Comment::find()
                ->from(['c' => (new Query())
                    ->select(['*', 'n' => "row_number() OVER (PARTITION BY $column ORDER BY created_at DESC, id DESC)"])
                    ->from(Comment::tableName())
                    ->where([$column => $ids, 'deleted_at' => null])])
                ->andWhere(['<=', 'n', self::LATEST])
                ->orderBy(['created_at' => SORT_ASC, 'id' => SORT_ASC])
                ->with('user')
                ->all();

            foreach ($boxes as $id => $sameTarget) {
                foreach ($sameTarget as $box) {
                    $box->count = (int)($counts[$id] ?? 0);
                }
            }
            foreach ($latest as $comment) {
                foreach ($boxes[$comment->$column] as $box) {
                    $box->latest[] = $comment;
                }
            }
        }
    }

    /**
     * @param NewsItem $item
     * @return FeedComments|null null for guests and items without a box
     */
    public static function of(NewsItem $item)
    {
        return $item->comments;
    }

    /**
     * @param string $column see Comment::TARGETS
     * @param int $id
     * @return FeedComments|null the box of the target as it is now, null if it is gone
     */
    public static function find($column, $id)
    {
        if (!isset(Comment::TARGETS[$column])) {
            return null;
        }

        /** @var Observe|Post|NewsItem|null $target */
        $target = Comment::TARGETS[$column]['class']::findOne($id);
        if ($target === null || ($target instanceof NewsItem && !$target->acceptsComments())) {
            return null;
        }

        $item = new NewsItem();
        self::load([[$item, $target]]);

        return $item->comments;
    }
}
