<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "activities".
 *
 * A single activity of a user, shown on the admin pages.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property int|null $observation_id the observation the activity is about, it may be deleted since
 * @property int|null $post_id the post it is about
 * @property int|null $comment_id the comment it is about
 * @property int|null $news_item_id the news item it is about (likes of earned badges), it may be deleted since
 * @property int|null $knowledge_article_id the article of the knowledge base it is about
 * @property int|null $target_user_id whom an admin's action is about (e.g. a reactivated account)
 * @property string|null $ip
 * @property string|null $user_agent
 * @property string $created_at
 *
 * @property Observe|null $observation also a deleted one
 * @property Post|null $post also a deleted one
 * @property Comment|null $comment also a deleted one
 * @property NewsItem|null $newsItem
 * @property KnowledgeArticle|null $knowledgeArticle also a deleted one
 * @property User|null $targetUser
 * @property User $user
 */
class Activity extends \yii\db\ActiveRecord
{
    const TYPE_LOGIN = 'login';
    const TYPE_LOGIN_FAILED = 'login_failed';
    const TYPE_LOGIN_RESET_LINK = 'login_reset_link';
    // every provider of SocialLogin has its own types, they end with the id of the provider
    const TYPE_LOGIN_GOOGLE = 'login_google';
    const TYPE_CONNECT_GOOGLE = 'connect_google';
    const TYPE_LOGOUT = 'logout';
    const TYPE_ACCOUNT_DEACTIVATE = 'account_deactivate';
    const TYPE_ACCOUNT_REACTIVATE = 'account_reactivate';
    const TYPE_EMAIL_CONFIRM = 'email_confirm';
    const TYPE_ROLE_CHANGE = 'role_change';
    const TYPE_OBSERVATION_CREATE = 'observation_create';
    const TYPE_OBSERVATION_UPDATE = 'observation_update';
    const TYPE_COMMENT = 'comment';
    const TYPE_POST_CREATE = 'post_create';
    const TYPE_POST_UPDATE = 'post_update';
    const TYPE_POST_DELETE = 'post_delete';
    const TYPE_COMMENT_DELETE = 'comment_delete';
    const TYPE_OBSERVATION_DELETE = 'observation_delete';
    const TYPE_EMAIL_CONFIRM_BY_ADMIN = 'email_confirm_by_admin';
    const TYPE_IDENTIFICATION = 'identification';
    const TYPE_AVATAR_UPLOAD = 'avatar_upload';
    const TYPE_AVATAR_CHANGE = 'avatar_change';
    const TYPE_AVATAR_DELETE = 'avatar_delete';
    const TYPE_LOCATION_CHANGE = 'location_change';
    const TYPE_LOCATION_DELETE = 'location_delete';
    const TYPE_LIKE = 'like';
    const TYPE_UNLIKE = 'unlike';
    const TYPE_KNOWLEDGE_CREATE = 'knowledge_create';
    const TYPE_KNOWLEDGE_UPDATE = 'knowledge_update';
    const TYPE_KNOWLEDGE_DELETE = 'knowledge_delete';

    const USER_AGENT_LENGTH = 255;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'activities';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['user_id', 'type'], 'required'],
            [['user_id', 'observation_id', 'post_id', 'comment_id', 'news_item_id', 'knowledge_article_id', 'target_user_id'], 'integer'],
            [['type'], 'in', 'range' => array_keys(self::getAllTypes())],
            [['ip'], 'string', 'max' => 45],
            [['user_agent'], 'string', 'max' => self::USER_AGENT_LENGTH],
            [['created_at'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'user_id' => 'Felhasználó',
            'type' => 'Tevékenység',
            'observation_id' => 'Észlelés',
            'ip' => 'IP cím',
            'user_agent' => 'Böngésző',
            'created_at' => 'Időpont (UTC)',
        ];
    }

    /**
     * @return array
     */
    public static function getAllTypes()
    {
        return [
            self::TYPE_LOGIN => 'Sikeres belépés',
            self::TYPE_LOGIN_FAILED => 'Sikertelen belépés',
            self::TYPE_LOGIN_RESET_LINK => 'Belépés jelszó-visszaállító linkkel',
            self::TYPE_LOGIN_GOOGLE => 'Belépés Google-fiókkal',
            self::TYPE_CONNECT_GOOGLE => 'Google-fiók összekapcsolása',
            self::TYPE_LOGOUT => 'Kilépés',
            self::TYPE_ACCOUNT_DEACTIVATE => 'Fiók deaktiválása',
            self::TYPE_ACCOUNT_REACTIVATE => 'Fiók újraaktiválása',
            self::TYPE_EMAIL_CONFIRM => 'Email cím megerősítése',
            self::TYPE_ROLE_CHANGE => 'Szerepkör módosítása',
            self::TYPE_OBSERVATION_CREATE => 'Észlelés feltöltése',
            self::TYPE_OBSERVATION_UPDATE => 'Észlelés módosítása',
            self::TYPE_COMMENT => 'Hozzászólás',
            self::TYPE_POST_CREATE => 'Blog vagy közlemény írása',
            self::TYPE_POST_UPDATE => 'Blog vagy közlemény módosítása',
            self::TYPE_POST_DELETE => 'Blog vagy közlemény törlése',
            self::TYPE_COMMENT_DELETE => 'Hozzászólás törlése',
            self::TYPE_OBSERVATION_DELETE => 'Észlelés törlése',
            self::TYPE_EMAIL_CONFIRM_BY_ADMIN => 'Email cím megerősítése kézzel',
            self::TYPE_IDENTIFICATION => 'Azonosítás szerkesztése',
            self::TYPE_AVATAR_UPLOAD => 'Profilkép feltöltése',
            self::TYPE_AVATAR_CHANGE => 'Profilkép cseréje',
            self::TYPE_AVATAR_DELETE => 'Profilkép törlése',
            self::TYPE_LOCATION_CHANGE => 'Helyszín megadása',
            self::TYPE_LOCATION_DELETE => 'Helyszín törlése',
            self::TYPE_LIKE => 'Tetszik jelölés',
            self::TYPE_UNLIKE => 'Tetszik visszavonása',
            self::TYPE_KNOWLEDGE_CREATE => 'Tudástár cikk írása',
            self::TYPE_KNOWLEDGE_UPDATE => 'Tudástár cikk módosítása',
            self::TYPE_KNOWLEDGE_DELETE => 'Tudástár cikk törlése',
        ];
    }

    /**
     * Logs an activity of a user. A failure is only written to the application log,
     * it must not break what the user is doing. For the same reason call it after the transaction is committed:
     * a failed insert would make the database reject the rest of the transaction.
     *
     * @param int $userId
     * @param string $type
     * @param int|null $observationId the observation the activity is about, if there is any
     * @param array $targets what else it is about: `post_id`, `comment_id`, `news_item_id`, `knowledge_article_id`, `target_user_id` (whom an admin's action
     * is about; left out if it is the user)
     */
    public static function log($userId, $type, $observationId = null, array $targets = [])
    {
        try {
            $request = Yii::$app->request;

            $activity = new self();
            $activity->user_id = $userId;
            $activity->type = $type;
            $activity->observation_id = $observationId;
            $activity->post_id = $targets['post_id'] ?? null;
            $activity->comment_id = $targets['comment_id'] ?? null;
            $activity->news_item_id = $targets['news_item_id'] ?? null;
            $activity->knowledge_article_id = $targets['knowledge_article_id'] ?? null;
            $targetUserId = $targets['target_user_id'] ?? null;
            $activity->target_user_id = $targetUserId !== null && (int)$targetUserId !== (int)$userId ? $targetUserId : null;
            // none in the console
            if ($request instanceof \yii\web\Request) {
                $activity->ip = $request->userIP;
                // it can be anything, the database would reject invalid UTF-8
                $activity->user_agent = mb_substr(mb_scrub((string)$request->userAgent, 'UTF-8'), 0, self::USER_AGENT_LENGTH, 'UTF-8');
            }

            if (!$activity->save()) {
                Yii::error(['Az aktivitás mentése nem sikerült.', $activity->errors], __METHOD__);
            }
        } catch (\Exception $e) {
            Yii::error($e, __METHOD__);
        }
    }

    /**
     * @return string
     */
    public function getTypeName()
    {
        return self::getAllTypes()[$this->type] ?? $this->type;
    }

    /**
     * @return \yii\db\ActiveQuery|ObservesQuery
     */
    public function getObservation()
    {
        return $this->hasOne(Observe::class, ['id' => 'observation_id'])->withDeleted();
    }

    /**
     * @return \yii\db\ActiveQuery|PostsQuery
     */
    public function getPost()
    {
        return $this->hasOne(Post::class, ['id' => 'post_id'])->withDeleted();
    }

    /**
     * @return \yii\db\ActiveQuery|CommentsQuery
     */
    public function getComment()
    {
        return $this->hasOne(Comment::class, ['id' => 'comment_id'])->withDeleted();
    }

    /**
     * @return \yii\db\ActiveQuery|NewsItemsQuery
     */
    public function getNewsItem()
    {
        return $this->hasOne(NewsItem::class, ['id' => 'news_item_id']);
    }

    /**
     * @return \yii\db\ActiveQuery|KnowledgeArticlesQuery
     */
    public function getKnowledgeArticle()
    {
        return $this->hasOne(KnowledgeArticle::class, ['id' => 'knowledge_article_id'])->withDeleted();
    }

    /**
     * @return \yii\db\ActiveQuery|UsersQuery
     */
    public function getTargetUser()
    {
        return $this->hasOne(User::class, ['id' => 'target_user_id']);
    }

    /**
     * @return \yii\db\ActiveQuery|UsersQuery
     */
    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    /**
     * {@inheritdoc}
     * @return ActivitiesQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new ActivitiesQuery(get_called_class());
    }
}
