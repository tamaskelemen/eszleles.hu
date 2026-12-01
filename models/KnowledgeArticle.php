<?php

namespace app\models;

use Yii;
use yii\db\Expression;
use yii\helpers\Html;
use yii\helpers\HtmlPurifier;
use yii\helpers\Url;

/**
 * This is the model class for table "knowledge_articles": an article of the knowledge base ("Tudástár"), written by
 * the moderators and admins in the browser (web/js/rich-editor.js with headings), see KnowledgeController.
 *
 * Every save that changes something adds a KnowledgeRevision, so the earlier versions can be seen and brought back.
 * Soft deleted (SoftDelete), the revisions stay.
 *
 * @property int $id
 * @property int $category_id
 * @property string $title
 * @property string $slug the title without accents for the URL
 * @property string|null $summary plain text
 * @property string $body sanitized HTML
 * @property int $sort smaller first in the category
 * @property int $created_by
 * @property int $updated_by
 * @property string $created_at
 * @property string $updated_at
 * @property string|null $deleted_at see SoftDelete
 * @property int|null $deleted_by
 *
 * @property KnowledgeCategory $category
 * @property User $creator
 * @property User $updater
 * @property KnowledgeRevision[] $revisions latest first
 */
class KnowledgeArticle extends \yii\db\ActiveRecord
{
    use SoftDelete;

    /** @var string the tags the editor can make, everything else is removed */
    const ALLOWED_HTML = 'p,br,div,strong,b,em,i,u,ul,ol,li,a[href],h2,h3,blockquote';

    /** @var string[] the attributes kept in the revisions; a save that changes none of them makes no new revision */
    const REVISED_ATTRIBUTES = ['category_id', 'title', 'summary', 'body'];

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'knowledge_articles';
    }

    /**
     * {@inheritdoc}
     * @return KnowledgeArticlesQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new KnowledgeArticlesQuery(get_called_class());
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['title', 'summary'], 'trim'],
            [['title', 'body', 'category_id'], 'required', 'message' => 'A mező kitöltése kötelező!'],
            [['title'], 'string', 'max' => 160, 'tooLong' => 'Legfeljebb 160 karakter lehet.'],
            [['summary'], 'string', 'max' => 300, 'tooLong' => 'Legfeljebb 300 karakter lehet.'],
            [['summary'], 'default', 'value' => null],
            [['body'], 'string', 'max' => 200000, 'tooLong' => 'Ez túl hosszú.'],
            [['body'], 'filter', 'filter' => [self::class, 'purify']],
            [['body'], function ($attribute) {
                if (Post::toPlainText($this->$attribute) === '') {
                    $this->addError($attribute, 'A mező kitöltése kötelező!');
                }
            }, 'skipOnEmpty' => false],
            [['category_id'], 'integer'],
            [['category_id'], 'exist', 'targetClass' => KnowledgeCategory::class, 'targetAttribute' => 'id',
                'message' => 'Válassz kategóriát.'],
            [['sort'], 'default', 'value' => 0],
            [['sort'], 'integer', 'message' => 'Egész szám legyen.'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'category_id' => 'Kategória',
            'title' => 'Cím',
            'summary' => 'Összefoglaló',
            'body' => 'Szöveg',
            'sort' => 'Sorrend a kategórián belül',
            'updated_at' => 'Módosítva',
        ];
    }

    /**
     * Only the tags of the editor stay; links typed in the text become clickable, the links of the site (e.g. to
     * another article) can be relative.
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
     * Who can write and edit the articles. The one place of the rule.
     *
     * @param User|null $user null for a guest
     * @return bool
     */
    public static function canEdit($user)
    {
        return $user !== null && $user->isModerator();
    }

    /**
     * @param User|null $user
     * @return bool
     */
    public static function canDelete($user)
    {
        return $user !== null && $user->isAdmin();
    }

    /**
     * Saves the article as the user and adds a revision if anything of REVISED_ATTRIBUTES changed.
     *
     * @param int $userId the editor
     * @param int|null $restoredFromId the revision brought back, see KnowledgeController::actionRestore()
     * @return bool false if it is not valid
     * @throws \Exception if the revision can not be saved
     */
    public function saveAll($userId, $restoredFromId = null)
    {
        if (!$this->validate()) {
            return false;
        }

        $isNew = $this->isNewRecord;
        $changed = $isNew;
        foreach (self::REVISED_ATTRIBUTES as $attribute) {
            // the integers come from the form as strings
            if (!$isNew && (string)$this->getOldAttribute($attribute) !== (string)$this->$attribute) {
                $changed = true;
            }
        }

        $this->slug = Post::makeSlug($this->title);
        if ($changed) {
            $this->updated_by = $userId;
            if ($isNew) {
                $this->created_by = $userId;
            } else {
                $this->updated_at = new Expression('now()');
            }
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $this->save(false);
            if ($changed) {
                $revision = new KnowledgeRevision([
                    'article_id' => $this->id,
                    'user_id' => $userId,
                    'category_id' => $this->category_id,
                    'title' => $this->title,
                    'summary' => $this->summary,
                    'body' => $this->body,
                    'restored_from_id' => $restoredFromId,
                ]);
                $revision->save(false);
            }
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }

        // updated_at comes from the database
        $this->refresh();

        if ($changed) {
            Activity::log($userId, $isNew ? Activity::TYPE_KNOWLEDGE_CREATE : Activity::TYPE_KNOWLEDGE_UPDATE, null, [
                'knowledge_article_id' => $this->id,
            ]);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function afterDelete()
    {
        parent::afterDelete();

        Activity::log($this->deleted_by ?? $this->updated_by, Activity::TYPE_KNOWLEDGE_DELETE, null, [
            'knowledge_article_id' => $this->id,
        ]);
    }

    /**
     * The body with an id on every second level heading, and the table of contents made of those headings.
     *
     * @return array [string $html, array $toc] the toc is a list of ['id' => ..., 'title' => ...]
     */
    public function getBodyWithContents()
    {
        $toc = [];
        $used = [];

        $html = preg_replace_callback('~<h2>(.*?)</h2>~s', function ($match) use (&$toc, &$used) {
            $title = trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $id = Post::makeSlug($title);
            $base = $id;
            for ($i = 2; isset($used[$id]); $i++) {
                $id = $base . '-' . $i;
            }
            $used[$id] = true;
            $toc[] = ['id' => $id, 'title' => $title];

            return '<h2 id="' . Html::encode($id) . '">' . $match[1] . '</h2>';
        }, $this->body);

        return [$html, $toc];
    }

    /**
     * @return string the summary, or the beginning of the text
     */
    public function getDescription()
    {
        if ($this->summary !== null && $this->summary !== '') {
            return $this->summary;
        }

        return \yii\helpers\StringHelper::truncateWords(Post::toPlainText($this->body), 30);
    }

    /**
     * @param bool|string $scheme see Url::to()
     * @return string
     */
    public function getUrl($scheme = false)
    {
        return Url::to(['/knowledge/view', 'id' => $this->id, 'slug' => $this->slug], $scheme);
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
    public function getCreator()
    {
        return $this->hasOne(User::class, ['id' => 'created_by']);
    }

    /**
     * @return \yii\db\ActiveQuery|UsersQuery
     */
    public function getUpdater()
    {
        return $this->hasOne(User::class, ['id' => 'updated_by']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getRevisions()
    {
        return $this->hasMany(KnowledgeRevision::class, ['article_id' => 'id'])->orderBy(['id' => SORT_DESC]);
    }
}
