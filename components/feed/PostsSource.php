<?php

namespace app\components\feed;

use app\components\Likes;
use app\models\Post;
use app\models\PostsQuery;
use yii\db\Expression;
use yii\web\View;

/**
 * Posts, latest first: the announcements on /kozlemenyek (in full) or the blogs of a user on the profile (the
 * beginning only). The announcements are not the author's own, they are never on the profile. Guests get the public ones only.
 *
 * The cursor is the keyset of the last shown one ("<created_at>|<id>").
 */
class PostsSource implements FeedSource
{
    /** @var int|null the blogs of this user, null for the announcements */
    private $userId;

    /** @var int|null the visitor, null for a guest */
    private $viewerId;

    /** @var bool whether the whole text is shown */
    private $isFull;

    /**
     * @param int|null $userId the blogs of this user, null for all the announcements
     * @param int|null $viewerId the visitor, null for a guest
     * @param bool $isFull whether the whole text is shown, otherwise the beginning
     */
    public function __construct($userId, $viewerId, $isFull)
    {
        $this->userId = $userId === null ? null : (int)$userId;
        $this->viewerId = $viewerId === null ? null : (int)$viewerId;
        $this->isFull = $isFull;
    }

    /**
     * @return PostsQuery
     */
    public function getQuery()
    {
        $query = Post::find()->visibleTo($this->viewerId);

        return $this->userId === null ? $query->announcements() : $query->blogs()->ofUser($this->userId);
    }

    /**
     * @inheritdoc
     */
    public function fetch($cursor, $limit)
    {
        $query = $this->getQuery()->with('user')->latestFirst();

        if ($cursor !== null) {
            if (!preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\|(\d+)$/', $cursor, $matches)) {
                throw new InvalidCursorException();
            }
            $query->andWhere(new Expression(
                '(posts.created_at, posts.id) < (CAST(:createdAt AS timestamp), :id)',
                [':createdAt' => $matches[1], ':id' => (int)$matches[2]]
            ));
        }

        if ($limit !== null) {
            // one more tells whether there is a next batch
            $query->limit($limit + 1);
        }

        $items = $query->all();
        $next = null;

        if ($limit !== null && count($items) > $limit) {
            $items = array_slice($items, 0, $limit);
            /** @var Post $last */
            $last = end($items);
            $next = $last->created_at . '|' . $last->id;
        }

        Post::loadCommentCounts($items);
        Likes::load($items);

        return new FeedPage($items, $next);
    }

    /**
     * @inheritdoc
     */
    public function renderItem(View $view, $item)
    {
        return $view->render('//post/_item', ['post' => $item, 'isFull' => $this->isFull]);
    }
}
