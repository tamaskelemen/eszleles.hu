<?php

namespace app\models;

/**
 * This is the ActiveQuery class for [[Post]].
 *
 * @see Post
 */
class PostsQuery extends \yii\db\ActiveQuery
{
    use SoftDeleteQuery;

    /**
     * {@inheritdoc}
     * @return Post[]|array
     */
    public function all($db = null)
    {
        return parent::all($db);
    }

    /**
     * {@inheritdoc}
     * @return Post|array|null
     */
    public function one($db = null)
    {
        return parent::one($db);
    }

    /**
     * @param int $id
     * @return PostsQuery
     */
    public function ofId($id)
    {
        return $this->andWhere(['posts.id' => $id]);
    }

    /**
     * @param int $userId
     * @return PostsQuery
     */
    public function ofUser($userId)
    {
        return $this->andWhere(['posts.user_id' => $userId]);
    }

    /**
     * @return PostsQuery
     */
    public function announcements()
    {
        return $this->andWhere(['posts.kind' => Post::KIND_ANNOUNCEMENT]);
    }

    /**
     * @return PostsQuery
     */
    public function blogs()
    {
        return $this->andWhere(['posts.kind' => Post::KIND_BLOG]);
    }

    /**
     * @return PostsQuery
     */
    public function isPublic()
    {
        return $this->andWhere(['posts.is_public' => true]);
    }

    /**
     * Guests see the public posts only.
     *
     * @param int|null $userId the visitor, null for a guest
     * @return PostsQuery
     */
    public function visibleTo($userId)
    {
        return $userId === null ? $this->isPublic() : $this;
    }

    /**
     * @return PostsQuery
     */
    public function latestFirst()
    {
        return $this->orderBy(['posts.created_at' => SORT_DESC, 'posts.id' => SORT_DESC]);
    }
}
