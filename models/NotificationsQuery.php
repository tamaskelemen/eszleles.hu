<?php

namespace app\models;

/**
 * This is the ActiveQuery class for [[Notification]].
 *
 * @see Notification
 */
class NotificationsQuery extends \yii\db\ActiveQuery
{
    /**
     * Leaves out the notifications about a comment or a post marked deleted (SoftDelete) and about a hidden news
     * item, whatever else the query asks for.
     *
     * {@inheritdoc}
     */
    public function prepare($builder)
    {
        $where = $this->where;
        list(, $alias) = $this->getTableNameAndAlias();
        $this->andWhere(['or', [$alias . '.comment_id' => null], ['exists', (new \yii\db\Query())
            ->from(['nc' => 'comments'])
            ->where("nc.id = $alias.comment_id")
            ->andWhere(['nc.deleted_at' => null])]]);
        $this->andWhere(['or', [$alias . '.post_id' => null], ['exists', (new \yii\db\Query())
            ->from(['np' => 'posts'])
            ->where("np.id = $alias.post_id")
            ->andWhere(['np.deleted_at' => null])]]);
        $this->andWhere(['or', [$alias . '.news_item_id' => null], ['exists', (new \yii\db\Query())
            ->from(['nn' => 'news_items'])
            ->where("nn.id = $alias.news_item_id")
            ->andWhere(['nn.hidden' => false])]]);

        try {
            return parent::prepare($builder);
        } finally {
            $this->where = $where;
        }
    }

    /**
     * {@inheritdoc}
     * @return Notification[]|array
     */
    public function all($db = null)
    {
        return parent::all($db);
    }

    /**
     * {@inheritdoc}
     * @return Notification|array|null
     */
    public function one($db = null)
    {
        return parent::one($db);
    }

    /**
     * @param $id integer
     * @return NotificationsQuery
     */
    public function ofUser($id)
    {
        return $this->andWhere(['user_id' => $id]);
    }

    /**
     * @return NotificationsQuery
     */
    public function unseen()
    {
        return $this->andWhere(['seen_at' => null]);
    }
}
