<?php

namespace app\models;

use app\components\BadgeSync;
use Yii;

/**
 * This is the model class for table "comments".
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $observation_id set if it is under an observation, see TARGETS
 * @property int|null $post_id set if it is under a post, see TARGETS
 * @property int|null $news_item_id set if it is under a news item (a new member, badges), see TARGETS
 * @property int|null $parent_id the first level comment this one replies to, null if this is a first level one
 * @property string|null $created_at
 * @property string|null $comment
 * @property string|null $deleted_at see SoftDelete
 * @property int|null $deleted_by
 *
 * @property Observe|null $observation
 * @property Post|null $post
 * @property NewsItem|null $newsItem
 * @property Comment|null $parent
 * @property Comment[] $replies
 * @property User $user
 */
class Comment extends \yii\db\ActiveRecord
{
    use SoftDelete;

    /**
     * @var array[] the kinds of things that can be commented on (CommentTarget), indexed by the column that points to
     * them; exactly one of the columns is set
     */
    const TARGETS = [
        'observation_id' => ['class' => Observe::class, 'relation' => 'observation'],
        'post_id' => ['class' => Post::class, 'relation' => 'post'],
        'news_item_id' => ['class' => NewsItem::class, 'relation' => 'newsItem'],
    ];

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'comments';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['user_id', 'observation_id', 'post_id', 'news_item_id', 'parent_id'], 'default', 'value' => null],
            [['user_id', 'observation_id', 'post_id', 'news_item_id', 'parent_id'], 'integer'],
            [['comment'], 'string'],
            [['observation_id'], 'exist', 'skipOnError' => true, 'targetClass' => Observe::class, 'targetAttribute' => ['observation_id' => 'id']],
            [['post_id'], 'exist', 'skipOnError' => true, 'targetClass' => Post::class, 'targetAttribute' => ['post_id' => 'id']],
            // only the kinds of items that have comments of their own, see NewsType::acceptsComments()
            [['news_item_id'], function () {
                $item = NewsItem::find()->published()->andWhere(['news_items.id' => $this->news_item_id])->one();
                if ($item === null || !$item->acceptsComments()) {
                    $this->addError('news_item_id', 'Ehhez a hírhez nem lehet hozzászólni.');
                }
            }, 'when' => function () {
                return $this->isNewRecord;
            }],
            [['observation_id'], function () {
                if (count(array_filter(array_keys(self::TARGETS), function ($column) {
                    return $this->$column !== null;
                })) !== 1) {
                    $this->addError('observation_id', 'Nem derül ki, mihez szól hozzá.');
                }
            }, 'skipOnEmpty' => false],
            // replies can not be replied, only first level comments of the same target
            [['parent_id'], 'exist', 'skipOnError' => true, 'targetClass' => self::class, 'targetAttribute' => ['parent_id' => 'id', 'observation_id' => 'observation_id', 'post_id' => 'post_id', 'news_item_id' => 'news_item_id'], 'filter' => ['parent_id' => null]],
            [['user_id'], 'exist', 'skipOnError' => true, 'targetClass' => User::class, 'targetAttribute' => ['user_id' => 'id']],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function afterSave($insert, $changedAttributes)
    {
        parent::afterSave($insert, $changedAttributes);

        if ($insert) {
            BadgeSync::markChanged($this->user_id);
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function afterSoftDelete($at, $by)
    {
        // the replies go with it
        foreach ($this->getReplies()->select('user_id')->column() as $userId) {
            BadgeSync::markChanged($userId);
        }
        self::updateAll(['deleted_at' => $at, 'deleted_by' => $by], ['parent_id' => $this->id, 'deleted_at' => null]);
        BadgeSync::markChanged($this->user_id);
    }

    /**
     * {@inheritdoc}
     */
    public function afterDelete()
    {
        parent::afterDelete();

        Activity::log($this->deleted_by ?? $this->user_id, Activity::TYPE_COMMENT_DELETE, $this->observation_id, [
            'post_id' => $this->post_id,
            'comment_id' => $this->id,
            'target_user_id' => $this->user_id,
        ]);
    }

    /**
     * Marks the comments of a target deleted with it (an observation or a post), with the same time.
     *
     * @param string $column see TARGETS
     * @param int $id
     * @param string $at
     * @param int|null $by
     */
    public static function deleteOfTarget($column, $id, $at, $by)
    {
        foreach (self::find()->select('user_id')->distinct()->where([$column => $id])->column() as $userId) {
            BadgeSync::markChanged($userId);
        }
        self::updateAll(['deleted_at' => $at, 'deleted_by' => $by], [$column => $id, 'deleted_at' => null]);
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'user_id' => 'User ID',
            'observation_id' => 'Observation ID',
            'post_id' => 'Post ID',
            'news_item_id' => 'News item ID',
            'parent_id' => 'Parent ID',
            'created_at' => 'Created At',
            'comment' => 'Comment',
        ];
    }

    /**
     * Gets query for [[Observation]].
     *
     * @return \yii\db\ActiveQuery|ObservesQuery
     */
    public function getObservation()
    {
        return $this->hasOne(Observe::class, ['id' => 'observation_id']);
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
     * @return string[] the relations of the targets, e.g. for with()
     */
    public static function targetRelations()
    {
        return array_column(self::TARGETS, 'relation');
    }

    /**
     * @return string the column of the target that is set, e.g. 'post_id'
     */
    public function getTargetColumn()
    {
        foreach (array_keys(self::TARGETS) as $column) {
            if ($this->$column !== null) {
                return $column;
            }
        }

        return 'observation_id';
    }

    /**
     * @return CommentTarget|null what it is under, null if that is gone
     */
    public function getTarget()
    {
        return $this->{self::TARGETS[$this->getTargetColumn()]['relation']};
    }

    /**
     * @return string the URL of the comment on the page of its target
     */
    public function getUrl()
    {
        $target = $this->getTarget();

        return ($target !== null ? $target->getCommentUrl() : '/') . '#hozzaszolas-' . $this->id;
    }

    /**
     * Gets query for [[User]].
     *
     * @return \yii\db\ActiveQuery|UsersQuery
     */
    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    /**
     * Gets query for [[Parent]].
     *
     * @return \yii\db\ActiveQuery|CommentsQuery
     */
    public function getParent()
    {
        return $this->hasOne(self::class, ['id' => 'parent_id']);
    }

    /**
     * Gets query for [[Replies]], oldest first.
     *
     * @return \yii\db\ActiveQuery|CommentsQuery
     */
    public function getReplies()
    {
        return $this->hasMany(self::class, ['parent_id' => 'id'])->orderBy(['created_at' => SORT_ASC, 'id' => SORT_ASC]);
    }

    /**
     * Everyone who should be notified about this comment, except the commenter.
     *
     * @return array notification types (`Notification::TYPE_*`) indexed by user id
     */
    public function getNotificationTypes()
    {
        $types = [];

        $ownerId = $this->getTarget()->getCommentOwnerId();
        if ($ownerId !== null) {
            $types[$ownerId] = Notification::TYPE_COMMENT;
        }

        if ($this->parent !== null) {
            foreach ($this->parent->replies as $reply) {
                if ($reply->user_id !== null) {
                    $types[$reply->user_id] = Notification::TYPE_THREAD_REPLY;
                }
            }

            // the first level commenter may have replied too, but it is still their comment
            if ($this->parent->user_id !== null) {
                $types[$this->parent->user_id] = Notification::TYPE_REPLY;
            }
        }

        unset($types[$this->user_id]);

        return $types;
    }

    /**
     * {@inheritdoc}
     * @return CommentsQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new CommentsQuery(get_called_class());
    }
}
