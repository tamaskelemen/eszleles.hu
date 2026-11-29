<?php

namespace app\models;

/**
 * This is the model class for table "likes": a user likes ("Tetszik") a post or a news item (earned badges); see
 * LikeTarget. Liking and unliking go through components/Likes, which also notifies and logs. Unliking removes the
 * row (a like is not content, the soft delete rule does not apply to it).
 *
 * @property int $id
 * @property int $user_id who likes it
 * @property int|null $post_id set if it is a post, see TARGETS
 * @property int|null $news_item_id set if it is a news item (earned badges), see TARGETS
 * @property string $created_at
 *
 * @property Post|null $post
 * @property NewsItem|null $newsItem
 * @property User $user
 */
class Like extends \yii\db\ActiveRecord
{
    /**
     * @var array[] the kinds of things that can be liked (LikeTarget), indexed by the column that points to them;
     * exactly one of the columns is set
     */
    const TARGETS = [
        'post_id' => ['class' => Post::class, 'relation' => 'post'],
        'news_item_id' => ['class' => NewsItem::class, 'relation' => 'newsItem'],
    ];

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'likes';
    }

    /**
     * @param LikeTarget $target
     * @return string the column of the likes that points to the target
     */
    public static function getColumn(LikeTarget $target)
    {
        foreach (self::TARGETS as $column => $config) {
            if ($target instanceof $config['class']) {
                return $column;
            }
        }

        throw new \LogicException('Not a target of likes: ' . get_class($target));
    }

    /**
     * @param string $column see TARGETS
     * @param int $id
     * @return LikeTarget|null null if it is not a target or it is gone (deleted ones too)
     */
    public static function findTarget($column, $id)
    {
        if (!isset(self::TARGETS[$column])) {
            return null;
        }

        return self::TARGETS[$column]['class']::findOne((int)$id);
    }

    /**
     * @return LikeTarget|null
     */
    public function getTarget()
    {
        foreach (self::TARGETS as $column => $config) {
            if ($this->$column !== null) {
                return $this->{$config['relation']};
            }
        }

        return null;
    }

    /**
     * @return \yii\db\ActiveQuery|PostsQuery
     */
    public function getPost()
    {
        return $this->hasOne(Post::class, ['id' => 'post_id']);
    }

    /**
     * @return \yii\db\ActiveQuery|NewsItemsQuery
     */
    public function getNewsItem()
    {
        return $this->hasOne(NewsItem::class, ['id' => 'news_item_id']);
    }

    /**
     * @return \yii\db\ActiveQuery|UsersQuery
     */
    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }
}
