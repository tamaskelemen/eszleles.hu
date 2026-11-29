<?php

namespace app\components\feed;

use app\components\news\NewsTypes;
use app\models\NewsItem;
use yii\db\Expression;
use yii\web\View;

/**
 * The news feed ("Hírek"), newest first, see README-hirek.md.
 *
 * The cursor is the keyset of the last fetched item ("<published_at>|<id>"), so new items do not shift the batches.
 * Items whose type is not in NewsTypes::TYPES are left out, as well as the ones their type can not show (e.g. the
 * subject is gone), so a batch can be shorter than asked.
 */
class NewsSource implements FeedSource
{
    /** @var int|null */
    private $viewerId;

    /** @var string[] keys of the types shown */
    private $types;

    /** @var int|null only the items of this user (the activity on the profile), null for everybody's */
    private $userId;

    /**
     * @param int|null $viewerId the visitor, null for a guest
     * @param string[] $groups NewsTypes::GROUP_* to show, empty for all
     * @param int|null $userId only the items of this user, null for everybody's
     */
    public function __construct($viewerId, array $groups = [], $userId = null)
    {
        $this->viewerId = $viewerId === null ? null : (int)$viewerId;
        $this->types = $groups ? NewsTypes::keysOfGroups($groups) : array_keys(NewsTypes::getAll());
        $this->userId = $userId === null ? null : (int)$userId;
    }

    /**
     * The activity of a user on their profile: the items done by them, as in the feed. The announcements are left
     * out, they are not the author's own (as on the blog tab).
     *
     * @param int $userId
     * @param int|null $viewerId the visitor, null for a guest
     * @return self
     */
    public static function ofUser($userId, $viewerId)
    {
        $groups = array_diff(array_keys(NewsTypes::getGroups()), [NewsTypes::GROUP_ANNOUNCEMENT]);

        return new self($viewerId, $groups, $userId);
    }

    /**
     * The feed of Hírek with the filters of its left column.
     *
     * @param int|null $viewerId the visitor, null for a guest
     * @param string[] $filters slugs from NewsTypes::parseFilters(), empty for all
     * @return self
     */
    public static function withFilters($viewerId, array $filters)
    {
        $source = new self($viewerId);
        if ($filters) {
            $source->types = NewsTypes::keysOfFilters($filters);
        }

        return $source;
    }

    /**
     * @inheritdoc
     */
    public function fetch($cursor, $limit)
    {
        $query = NewsItem::find()
            ->published()
            ->visibleTo($this->viewerId)
            ->ofTypes($this->types)
            ->with('user')
            ->orderBy(['published_at' => SORT_DESC, 'id' => SORT_DESC]);

        if ($this->userId !== null) {
            $query->andWhere(['news_items.user_id' => $this->userId]);
        }

        if ($cursor !== null) {
            list($publishedAt, $id) = self::parseCursor($cursor);
            $query->andWhere(new Expression(
                '(published_at, id) < (CAST(:publishedAt AS timestamp), :id)',
                [':publishedAt' => $publishedAt, ':id' => $id]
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
            /** @var NewsItem $last */
            $last = end($items);
            $next = $last->published_at . '|' . $last->id;
        }

        return new FeedPage(self::prepare($items), $next);
    }

    /**
     * One item of the feed by its id, for its own page.
     *
     * @param int $id
     * @return NewsItem|null null if it is not in the feed (not published yet, hidden, not for this visitor...)
     */
    public function fetchOne($id)
    {
        $item = NewsItem::find()
            ->published()
            ->visibleTo($this->viewerId)
            ->ofTypes($this->types)
            ->with('user')
            ->andWhere(['news_items.id' => (int)$id])
            ->one();

        return $item === null ? null : (self::prepare([$item])[0] ?? null);
    }

    /**
     * @inheritdoc
     * @param NewsItem $item
     */
    public function renderItem(View $view, $item)
    {
        return $item->getNewsType()->render($view, $item);
    }

    /**
     * Lets every type load what its items need, and leaves out what can not be shown.
     *
     * @param NewsItem[] $items
     * @return NewsItem[]
     */
    private static function prepare(array $items)
    {
        $byType = [];
        foreach ($items as $item) {
            $byType[$item->type][] = $item;
        }
        foreach ($byType as $key => $typeItems) {
            NewsTypes::get($key)->prepare($typeItems);
        }

        return array_values(array_filter($items, function (NewsItem $item) {
            return $item->getNewsType()->isShown($item);
        }));
    }

    /**
     * @param string $cursor
     * @return array [published_at, id]
     * @throws InvalidCursorException
     */
    private static function parseCursor($cursor)
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?)\|(\d+)$/', $cursor, $matches)) {
            throw new InvalidCursorException();
        }

        return [$matches[1], (int)$matches[2]];
    }
}
