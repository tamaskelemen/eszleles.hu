<?php

namespace app\components\news;

use app\models\NewsItem;
use yii\web\View;

/**
 * A kind of news feed item (an upload, a new member, a full moon...). To add one, write a subclass, its view in
 * views/news/types/_<key>.php and list it in NewsTypes::TYPES. Removing it from that list hides its items everywhere,
 * the rows stay.
 *
 * The view usually renders one of the shared layouts: `//news/_compact` (a small picture and one line) or
 * `//news/_card` (title, text, big image), but it can have its own markup.
 */
abstract class NewsType
{
    /** A group of the same things stays open this many hours after it was started, see recordGrouped() */
    const GROUP_HOURS = 3;

    /**
     * @return string stored in news_items.type (at most 32 characters), also the name of the view
     */
    abstract public function getKey();

    /**
     * @return string Hungarian name, for the admin pages
     */
    abstract public function getLabel();

    /**
     * @return string one of the NewsTypes::GROUP_* constants, for the filters of the feed
     */
    abstract public function getGroup();

    /**
     * Loads what the items of a batch need (subjects, users...) at once, so rendering them does not query one by one.
     * Fill NewsItem::$subject here.
     *
     * @param NewsItem[] $items items of this type in a batch
     */
    public function prepare(array $items)
    {
    }

    /**
     * @param NewsItem $item
     * @return bool false if the item can not be shown, e.g. its subject is gone
     */
    public function isShown(NewsItem $item)
    {
        return true;
    }

    /**
     * Whether members can comment on the item itself (Comment::TARGETS `news_item_id`), with the comment box of the
     * feed under it and every comment on its page (/hirek/<id>). Not for the items that are commented on their
     * subject (a post, a single upload); `prepare()` loads the boxes with FeedComments::load().
     *
     * @return bool
     */
    public function acceptsComments()
    {
        return false;
    }

    /**
     * Whether members can like the item itself (Like::TARGETS `news_item_id`), with the like button on it. Not for
     * the items that are liked on their subject (a post); `prepare()` loads the buttons with Likes::load().
     *
     * @return bool
     */
    public function acceptsLikes()
    {
        return false;
    }

    /**
     * @param NewsItem $item
     * @return string what the member of the item is notified about, "N embernek" precedes it and the title follows
     * it, see LikeTarget::getLikeNotificationText()
     */
    public function getLikeNotificationText(NewsItem $item)
    {
        return 'tetszik a rólad szóló hír:';
    }

    /**
     * @param NewsItem $item
     * @return string plain text name of the item in the notifications about its comments, see CommentTarget
     */
    public function getCommentTitle(NewsItem $item)
    {
        return $this->getLabel();
    }

    /**
     * @param NewsItem $item
     * @return string what the member of the item is notified about, see CommentTarget::getCommentNotificationText()
     */
    public function getCommentNotificationText(NewsItem $item)
    {
        return 'hozzászólt a rólad szóló hírhez:';
    }

    /**
     * @param View $view
     * @param NewsItem $item
     * @return string HTML of the item
     */
    public function render(View $view, NewsItem $item)
    {
        return $view->render('//news/types/_' . $this->getKey(), ['item' => $item, 'type' => $this]);
    }

    /**
     * Adds a thing (e.g. an observation) to the open group of the same kind, or starts a new group, so a burst of
     * them makes one item. A group is open for GROUP_HOURS after it was started; adding to it moves it to the top.
     *
     * @param array $attributes of a new item: type, user_id, subject_type, subject_id, is_personal, payload; the
     * payload is merged into the one of an open group, the subject replaces its subject
     * @param string[] $match the attributes an open group must have the same, e.g. ['type', 'user_id']
     * @param string $listKey the ids of the group are in this list of the payload
     * @param int|string $id of the thing, a string if it has no id of its own (e.g. a badge)
     * @param string|null $at when it happened ('Y-m-d H:i:s', the time zone of the database), null for now; a
     * rebuild passes the original times in order
     * @return NewsItem
     * @throws \yii\db\Exception if the item can not be saved
     */
    protected static function recordGrouped(array $attributes, array $match, $listKey, $id, $at = null)
    {
        $at = $at ?? date('Y-m-d H:i:s');
        $id = is_numeric($id) ? (int)$id : (string)$id;

        $query = NewsItem::find()
            ->andWhere(array_intersect_key($attributes, array_flip($match)))
            ->andWhere(['>=', 'created_at', date('Y-m-d H:i:s', strtotime($at) - static::GROUP_HOURS * 3600)])
            ->andWhere(['<=', 'created_at', $at])
            ->orderBy(['id' => SORT_DESC]);
        $item = $query->one();

        $payload = $attributes['payload'] ?? [];
        unset($attributes['payload']);

        if ($item === null) {
            $item = new NewsItem($attributes);
            $item->created_at = $at;
            $item->payload = [$listKey => [$id]] + $payload;
        } else {
            $ids = $item->getPayloadValue($listKey, []);
            $ids[] = $id;
            $item->payload = array_merge($item->payload ?: [], $payload, [$listKey => array_values(array_unique($ids))]);
            $item->subject_type = $attributes['subject_type'] ?? $item->subject_type;
            $item->subject_id = $attributes['subject_id'] ?? $item->subject_id;
        }

        $item->published_at = $at;

        if (!$item->save()) {
            throw new \yii\db\Exception('A hír mentése nem sikerült.', $item->errors);
        }

        return $item;
    }
}
