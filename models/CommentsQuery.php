<?php

namespace app\models;

/**
 * This is the ActiveQuery class for [[Comment]].
 *
 * @see Comment
 */
class CommentsQuery extends \yii\db\ActiveQuery
{
    use SoftDeleteQuery;

    /*public function active()
    {
        return $this->andWhere('[[status]]=1');
    }*/

    /**
     * {@inheritdoc}
     * @return Comment[]|array
     */
    public function all($db = null)
    {
        return parent::all($db);
    }

    /**
     * {@inheritdoc}
     * @return Comment|array|null
     */
    public function one($db = null)
    {
        return parent::one($db);
    }

    /**
     * @return CommentsQuery
     */
    public function firstLevel()
    {
        return $this->andWhere(['parent_id' => null]);
    }
}
