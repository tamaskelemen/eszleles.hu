<?php

namespace app\models;

/**
 * This is the model class for table "knowledge_revisions": a saved version of a knowledge base article, see
 * KnowledgeArticle::saveAll(). The latest one is the current text.
 *
 * @property int $id
 * @property int $article_id
 * @property int $user_id who saved it
 * @property int $category_id
 * @property string $title
 * @property string|null $summary
 * @property string $body sanitized HTML
 * @property int|null $restored_from_id the earlier revision this one brought back
 * @property string $created_at
 *
 * @property KnowledgeArticle $article also a deleted one
 * @property KnowledgeCategory|null $category
 * @property User $user
 * @property KnowledgeRevision|null $restoredFrom
 */
class KnowledgeRevision extends \yii\db\ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'knowledge_revisions';
    }

    /**
     * @return \yii\db\ActiveQuery|KnowledgeArticlesQuery
     */
    public function getArticle()
    {
        return $this->hasOne(KnowledgeArticle::class, ['id' => 'article_id'])->withDeleted();
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getCategory()
    {
        return $this->hasOne(KnowledgeCategory::class, ['id' => 'category_id']);
    }

    /**
     * @return \yii\db\ActiveQuery|UsersQuery
     */
    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getRestoredFrom()
    {
        return $this->hasOne(self::class, ['id' => 'restored_from_id']);
    }
}
