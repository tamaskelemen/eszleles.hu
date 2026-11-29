<?php

namespace app\models;

use app\components\news\NewsType;
use app\components\news\NewsTypes;
use yii\helpers\Url;

/**
 * This is the model class for table "news_items".
 *
 * One item of the news feed ("Hírek"), see README-hirek.md. How it looks and what it is about is decided by its type,
 * see NewsTypes.
 *
 * Some kinds of items have comments of their own (a new member, badges), see NewsType::acceptsComments(); the others
 * are commented on their subject (a post, an observation) or not at all. The same for the likes (badges), see
 * NewsType::acceptsLikes().
 *
 * @property int $id
 * @property string $type key of a NewsType
 * @property int|null $user_id who did it, null for the sky events
 * @property string|null $subject_type what the item is about, e.g. 'observation'
 * @property int|null $subject_id
 * @property string $published_at it is shown from then on
 * @property array|null $payload data of the type
 * @property bool $is_personal only for the followers of the user
 * @property bool $hidden hidden by the admin
 * @property bool $members_only not for guests (internal announcements)
 * @property string $created_at
 *
 * @property User|null $user
 */
class NewsItem extends \yii\db\ActiveRecord implements CommentTarget, LikeTarget
{
    /**
     * @var mixed what the item is about, loaded by NewsType::prepare() (e.g. an Observe), null if it is not loaded
     * or it is gone
     */
    public $subject;

    /**
     * @var \app\components\news\FeedComments|null the comment box, loaded by NewsType::prepare() for members
     */
    public $comments;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'news_items';
    }

    /**
     * {@inheritdoc}
     * @return NewsItemsQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new NewsItemsQuery(get_called_class());
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['type', 'published_at'], 'required'],
            [['type'], 'in', 'range' => array_keys(NewsTypes::getAll())],
            [['user_id', 'subject_id'], 'integer'],
            [['subject_type'], 'string', 'max' => 32],
            [['is_personal', 'hidden', 'members_only'], 'boolean'],
            [['published_at', 'payload'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'type' => 'Típus',
            'user_id' => 'Felhasználó',
            'subject_type' => 'Tárgy típusa',
            'subject_id' => 'Tárgy',
            'published_at' => 'Megjelenés',
            'payload' => 'Adatok',
            'is_personal' => 'Csak követőknek',
            'hidden' => 'Elrejtve',
            'created_at' => 'Létrehozva',
        ];
    }

    /**
     * @return NewsType|null null if the type is not in NewsTypes::TYPES (any more)
     */
    public function getNewsType()
    {
        return NewsTypes::get($this->type);
    }

    /**
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function getPayloadValue($key, $default = null)
    {
        return is_array($this->payload) && array_key_exists($key, $this->payload) ? $this->payload[$key] : $default;
    }

    /**
     * @return \yii\db\ActiveQuery|UsersQuery
     */
    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    /**
     * @return \yii\db\ActiveQuery|CommentsQuery
     */
    public function getItemComments()
    {
        return $this->hasMany(Comment::class, ['news_item_id' => 'id']);
    }

    /**
     * @return bool whether members can comment on the item itself, see NewsType::acceptsComments()
     */
    public function acceptsComments()
    {
        $type = $this->getNewsType();

        return $type !== null && $type->acceptsComments() && !$this->hidden && !$this->is_personal;
    }

    /**
     * @return bool whether members can like the item itself, see NewsType::acceptsLikes()
     */
    public function acceptsLikes()
    {
        $type = $this->getNewsType();

        return $type !== null && $type->acceptsLikes() && !$this->hidden && !$this->is_personal;
    }

    /**
     * {@inheritdoc}
     */
    public function getLikeOwnerId()
    {
        return $this->user_id;
    }

    /**
     * {@inheritdoc}
     */
    public function isLikeableBy($userId)
    {
        // the page of an item is for members only
        return $userId !== null && $this->acceptsLikes();
    }

    /**
     * {@inheritdoc}
     */
    public function getLikeUrl()
    {
        return $this->getCommentUrl();
    }

    /**
     * {@inheritdoc}
     */
    public function getLikeTitle()
    {
        return $this->getCommentTitle();
    }

    /**
     * {@inheritdoc}
     */
    public function getLikePicture()
    {
        return $this->getCommentPicture();
    }

    /**
     * {@inheritdoc}
     */
    public function getLikeNotificationText()
    {
        $type = $this->getNewsType();

        return $type !== null ? $type->getLikeNotificationText($this) : 'tetszik a rólad szóló hír:';
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentUrl()
    {
        return Url::to(['/news/view', 'id' => $this->id]);
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentOwnerId()
    {
        return $this->user_id;
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentTitle()
    {
        $type = $this->getNewsType();

        return $type !== null ? $type->getCommentTitle($this) : 'Hír';
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentPicture()
    {
        return $this->user !== null ? $this->user->getAvatarUrl() : '/pictures/noimage.png';
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentNotificationText()
    {
        $type = $this->getNewsType();

        return $type !== null ? $type->getCommentNotificationText($this) : 'hozzászólt egy hírhez:';
    }
}
