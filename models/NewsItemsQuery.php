<?php

namespace app\models;

use yii\db\Expression;

/**
 * This is the ActiveQuery class for [[NewsItem]].
 *
 * @see NewsItem
 */
class NewsItemsQuery extends \yii\db\ActiveQuery
{
    /**
     * {@inheritdoc}
     * @return NewsItem[]|array
     */
    public function all($db = null)
    {
        return parent::all($db);
    }

    /**
     * {@inheritdoc}
     * @return NewsItem|array|null
     */
    public function one($db = null)
    {
        return parent::one($db);
    }

    /**
     * The items already shown and not hidden.
     *
     * @return NewsItemsQuery
     */
    public function published()
    {
        return $this
            ->andWhere(['<=', 'news_items.published_at', new Expression('now()')])
            ->andWhere(['news_items.hidden' => false]);
    }

    /**
     * @param string[] $types keys of NewsType
     * @return NewsItemsQuery
     */
    public function ofTypes(array $types)
    {
        return $this->andWhere(['news_items.type' => $types]);
    }

    /**
     * @param string $type
     * @param int $id
     * @return NewsItemsQuery
     */
    public function ofSubject($type, $id)
    {
        return $this->andWhere(['news_items.subject_type' => $type, 'news_items.subject_id' => $id]);
    }

    /**
     * The items a visitor may see: everything but the personal items, those are for the followers of the user
     * only. Until following is built (phase 6 of README-hirek.md) nobody gets them. Guests don't get the members only
     * items (internal announcements).
     *
     * @param int|null $userId the visitor, null for a guest
     * @return NewsItemsQuery
     */
    public function visibleTo($userId)
    {
        if ($userId === null) {
            $this->andWhere(['news_items.members_only' => false]);
        }

        return $this->andWhere(['news_items.is_personal' => false]);
    }
}
