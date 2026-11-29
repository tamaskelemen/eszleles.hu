<?php

namespace app\models;

use app\components\Helper;
use app\components\news\PostNews;
use Yii;
use yii\db\Expression;
use yii\helpers\FileHelper;
use yii\helpers\HtmlPurifier;
use yii\helpers\StringHelper;
use yii\helpers\Url;
use yii\web\UploadedFile;

/**
 * This is the model class for table "posts".
 *
 * A blog of a member or an announcement of the admin (public or internal), see README-hirek.md (phase 4). The body is
 * HTML from the editor (web/js/rich-editor.js), sanitized by purify() on every save.
 *
 * @property int $id
 * @property int $user_id the author
 * @property string $kind KIND_*
 * @property bool $is_public false = internal announcement, members only
 * @property string $title
 * @property string $slug the title without accents for the URL
 * @property string $body sanitized HTML
 * @property string|null $image_path
 * @property int|null $image_width
 * @property int|null $image_height
 * @property string|null $anchor the id of the article on the old home page
 * @property string $created_at
 * @property string $updated_at
 * @property string|null $deleted_at see SoftDelete
 * @property int|null $deleted_by
 *
 * @property User $user
 * @property Comment[] $comments
 */
class Post extends \yii\db\ActiveRecord implements CommentTarget, LikeTarget
{
    use SoftDelete;

    const KIND_BLOG = 'blog';
    const KIND_ANNOUNCEMENT = 'announcement';

    const IMAGE_SIZE = 1280;
    const IMAGE_DIR = '/uploads/posts';

    /** @var int number of words of the beginning shown in the lists (profile, home page, Hírek) */
    const EXCERPT_WORDS = 50;

    /** @var string[] the tags the editor can make, everything else is removed */
    const ALLOWED_HTML = 'p,br,div,strong,b,em,i,u,ul,ol,li,a[href]';

    /** @var UploadedFile|null */
    public $imageFile;

    /** @var bool whether the image is removed */
    public $removeImage = false;

    /** @var int|null number of comments (with the replies), if it was loaded with the others */
    private $commentCount;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'posts';
    }

    /**
     * {@inheritdoc}
     * @return PostsQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new PostsQuery(get_called_class());
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['title', 'body'], 'required', 'message' => 'A mező kitöltése kötelező!'],
            [['title'], 'trim'],
            [['title'], 'string', 'max' => 160, 'tooLong' => 'Legfeljebb 160 karakter lehet.'],
            [['body'], 'string', 'max' => 100000, 'tooLong' => 'Ez túl hosszú.'],
            [['body'], 'filter', 'filter' => [self::class, 'purify']],
            [['body'], function ($attribute) {
                if (self::toPlainText($this->$attribute) === '') {
                    $this->addError($attribute, 'A mező kitöltése kötelező!');
                }
            }],
            [['is_public', 'removeImage'], 'boolean'],
            [['imageFile'], 'image', 'skipOnEmpty' => true, 'extensions' => 'jpg, jpeg, png, gif, webp',
                'wrongExtension' => 'Csak JPG, PNG, GIF vagy WEBP kép lehet.'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'title' => 'Cím',
            'body' => 'Szöveg',
            'is_public' => 'Nyilvános (vendégek is látják, és a főoldalon is megjelenik)',
            'imageFile' => 'Kép',
            'removeImage' => 'Kép törlése',
            'created_at' => 'Létrehozva',
        ];
    }

    /**
     * Only the tags of the editor stay; links typed in the text become clickable.
     *
     * @param string|null $html
     * @return string
     */
    public static function purify($html)
    {
        return trim(HtmlPurifier::process((string)$html, [
            'HTML.Allowed' => self::ALLOWED_HTML,
            'URI.AllowedSchemes' => ['http' => true, 'https' => true, 'mailto' => true],
            'AutoFormat.Linkify' => true,
            'AutoFormat.RemoveEmpty' => true,
            'HTML.TargetBlank' => true,
            'HTML.Nofollow' => true,
        ]));
    }

    /**
     * @param string $html
     * @return string the text without tags, the blocks separated by spaces
     */
    public static function toPlainText($html)
    {
        $text = strip_tags(preg_replace('~<(br|/p|/div|/li)[^>]*>~i', '$0 ', (string)$html));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('~\s+~u', ' ', $text));
    }

    /**
     * @param string $title
     * @return string lowercase letters, digits and dashes, e.g. "az-egterkep"
     */
    public static function makeSlug($title)
    {
        $slug = mb_strtolower((string)Helper::replaceUnaccent((string)$title), 'UTF-8');
        // the Hungarian double acute letters are not in replaceUnaccent()
        $slug = strtr($slug, ['ő' => 'o', 'ű' => 'u']);
        $slug = trim(preg_replace('~[^a-z0-9]+~', '-', $slug), '-');

        return mb_substr($slug, 0, 80) ?: 'bejegyzes';
    }

    /**
     * Whether a user can write a blog. The one place of the rule (README-hirek.md).
     *
     * @param User|null $user null for a guest
     * @return bool
     */
    public static function canCreate($user)
    {
        return $user !== null;
    }

    /**
     * @param User|null $user
     * @return bool
     */
    public function canUpdate($user)
    {
        if ($user === null) {
            return false;
        }

        if ($this->isAnnouncement()) {
            return $user->isAdmin();
        }

        return $user->id === $this->user_id || $user->isAdmin();
    }

    /**
     * @param User|null $user
     * @return bool
     */
    public function canDelete($user)
    {
        return $this->canUpdate($user);
    }

    /**
     * @param int|null $userId the visitor, null for a guest
     * @return bool
     */
    public function isVisibleTo($userId)
    {
        return $this->is_public || $userId !== null;
    }

    /**
     * @return bool
     */
    public function isAnnouncement()
    {
        return $this->kind === self::KIND_ANNOUNCEMENT;
    }

    /**
     * Saves the post with its image; a new one is put in the news feed, a new announcement notifies every member.
     *
     * @return bool false if it is not valid
     * @throws \Exception if the image, the news item or the notifications can not be saved
     */
    public function saveAll()
    {
        $this->imageFile = UploadedFile::getInstance($this, 'imageFile');
        if ($this->kind === self::KIND_BLOG) {
            $this->is_public = true;
        }
        if (!$this->validate()) {
            return false;
        }

        $isNew = $this->isNewRecord;
        $this->slug = self::makeSlug($this->title);
        if (!$isNew) {
            $this->updated_at = new Expression('now()');
        }

        $transaction = Yii::$app->db->beginTransaction();
        $newFile = null;
        $oldFile = $this->image_path;

        try {
            $this->save(false);

            if ($this->imageFile !== null) {
                $path = self::IMAGE_DIR . '/' . $this->id . '-' . time() . '.jpg';
                $newFile = Yii::getAlias('@webroot') . $path;
                FileHelper::createDirectory(dirname($newFile));
                list($width, $height) = Image::resizeToFit($this->imageFile->tempName, $newFile, self::IMAGE_SIZE, self::IMAGE_SIZE, Image::MEDIUM_QUALITY);
                $this->updateAttributes(['image_path' => $path, 'image_width' => $width, 'image_height' => $height]);
            } elseif ($this->removeImage) {
                $this->updateAttributes(['image_path' => null, 'image_width' => null, 'image_height' => null]);
            }

            // created_at comes from the database
            $this->refresh();
            PostNews::sync($this);
            if ($isNew && $this->isAnnouncement()) {
                Notification::createForAnnouncement($this);
            }
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollBack();
            if ($newFile !== null) {
                @unlink($newFile);
            }
            throw $e;
        }

        if ($oldFile !== null && $oldFile !== $this->image_path) {
            self::deleteImageFile($oldFile);
        }

        if ($isNew) {
            Activity::log($this->user_id, Activity::TYPE_POST_CREATE, null, ['post_id' => $this->id]);
        } else {
            // the author or an admin
            $editorId = Yii::$app->has('user') && !Yii::$app->user->isGuest ? Yii::$app->user->id : $this->user_id;
            Activity::log($editorId, Activity::TYPE_POST_UPDATE, null, ['post_id' => $this->id, 'target_user_id' => $this->user_id]);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    protected function afterSoftDelete($at, $by)
    {
        // the comments go with it; the image is kept for a restore, the news items leave the post out by themselves
        Comment::deleteOfTarget('post_id', $this->id, $at, $by);
    }

    /**
     * {@inheritdoc}
     */
    public function afterDelete()
    {
        parent::afterDelete();

        Activity::log($this->deleted_by ?? $this->user_id, Activity::TYPE_POST_DELETE, null, [
            'post_id' => $this->id,
            'target_user_id' => $this->user_id,
        ]);
    }

    /**
     * Only the uploaded images are deleted, not the pictures of the site the migrated articles use.
     *
     * @param string $path
     */
    private static function deleteImageFile($path)
    {
        if (strpos($path, self::IMAGE_DIR . '/') === 0) {
            @unlink(Yii::getAlias('@webroot') . $path);
        }
    }

    /**
     * @param bool|string $scheme see Url::to()
     * @return string
     */
    public function getUrl($scheme = false)
    {
        return Url::to(['/post/view', 'id' => $this->id, 'slug' => $this->slug], $scheme);
    }

    /**
     * @return string the text without tags
     */
    public function getPlainText()
    {
        return self::toPlainText($this->body);
    }

    /**
     * @param int $words
     * @return bool whether the text is longer than the beginning shown in the lists
     */
    public function isLong($words = self::EXCERPT_WORDS)
    {
        return StringHelper::countWords($this->getPlainText()) > $words;
    }

    /**
     * @param int $words
     * @return string HTML of the beginning, cut between words, with the formatting kept and the tags closed
     */
    public function getExcerpt($words = self::EXCERPT_WORDS)
    {
        if (!$this->isLong($words)) {
            return $this->body;
        }

        $html = rtrim(StringHelper::truncateWords($this->body, $words, '', true));

        // the ellipsis goes inside the last paragraph, not under it
        return preg_replace('~[\s,;:.]*((?:</[a-z]+>\s*)*)$~', '…$1', $html, 1);
    }

    /**
     * @return string Hungarian name of the kind
     */
    public function getKindName()
    {
        if ($this->isAnnouncement()) {
            return $this->is_public ? 'Közlemény' : 'Belső közlemény';
        }

        return 'Blog';
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentUrl()
    {
        return $this->getUrl();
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
        return $this->title;
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentPicture()
    {
        if ($this->image_path !== null) {
            return $this->image_path;
        }

        return $this->user !== null ? $this->user->getAvatarUrl() : '/pictures/noimage.png';
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentNotificationText()
    {
        return $this->isAnnouncement() ? 'hozzászólt a közleményedhez:' : 'hozzászólt a blogodhoz:';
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
        return $this->isVisibleTo($userId);
    }

    /**
     * {@inheritdoc}
     */
    public function getLikeUrl()
    {
        return $this->getUrl();
    }

    /**
     * {@inheritdoc}
     */
    public function getLikeTitle()
    {
        return $this->title;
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
        return $this->isAnnouncement() ? 'tetszik a közleményed:' : 'tetszik a blogod:';
    }

    /**
     * @return int number of comments with the replies
     */
    public function getCommentCount()
    {
        if ($this->commentCount === null) {
            $this->commentCount = (int)$this->getComments()->count();
        }

        return $this->commentCount;
    }

    /**
     * @param int $count loaded with the other posts, see PostNews::loadPosts()
     */
    public function setCommentCount($count)
    {
        $this->commentCount = $count;
    }

    /**
     * Loads the number of comments of the posts in one query.
     *
     * @param Post[] $posts
     */
    public static function loadCommentCounts(array $posts)
    {
        $ids = array_map(function (Post $post) {
            return $post->id;
        }, $posts);
        $counts = (new \yii\db\Query())
            ->select(['count' => 'count(*)', 'post_id'])
            ->from('comments')
            ->where(['post_id' => $ids, 'deleted_at' => null])
            ->groupBy('post_id')
            ->indexBy('post_id')
            ->column();

        foreach ($posts as $post) {
            $post->setCommentCount((int)($counts[$post->id] ?? 0));
        }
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
    public function getComments()
    {
        return $this->hasMany(Comment::class, ['post_id' => 'id']);
    }
}
