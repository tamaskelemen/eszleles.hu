<?php

namespace app\models;

use yii\db\Expression;
use yii\helpers\Url;

/**
 * This is the model class for table "knowledge_categories": a chapter of the knowledge base ("Tudástár"), see
 * KnowledgeController.
 *
 * @property int $id
 * @property string $title
 * @property string $slug /tudastar/<slug>
 * @property string|null $description plain text
 * @property int $sort smaller first
 * @property string $created_at
 * @property string $updated_at
 *
 * @property KnowledgeArticle[] $articles
 */
class KnowledgeCategory extends \yii\db\ActiveRecord
{
    /** @var string[] the slugs the routes of /tudastar/... use, see config/url_rules.php */
    const RESERVED_SLUGS = ['uj', 'kategoriak', 'cikk', 'valtozat'];

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'knowledge_categories';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['title'], 'trim'],
            [['title'], 'required', 'message' => 'A mező kitöltése kötelező!'],
            [['title'], 'string', 'max' => 120, 'tooLong' => 'Legfeljebb 120 karakter lehet.'],
            [['description'], 'trim'],
            [['description'], 'string', 'max' => 1000, 'tooLong' => 'Legfeljebb 1000 karakter lehet.'],
            [['description'], 'default', 'value' => null],
            [['sort'], 'default', 'value' => 0],
            [['sort'], 'integer', 'message' => 'Egész szám legyen.'],
            [['title'], function ($attribute) {
                $slug = self::makeSlug($this->title);
                if (in_array($slug, self::RESERVED_SLUGS, true)) {
                    $this->addError($attribute, 'Ez a cím foglalt, válassz másikat.');
                    return;
                }
                $taken = self::find()->where(['slug' => $slug])->andFilterWhere(['<>', 'id', $this->id])->exists();
                if ($taken) {
                    $this->addError($attribute, 'Már van ilyen című kategória.');
                }
            }],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'title' => 'Cím',
            'description' => 'Leírás',
            'sort' => 'Sorrend',
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }

        $this->slug = self::makeSlug($this->title);
        if (!$insert) {
            $this->updated_at = new Expression('now()');
        }

        return true;
    }

    /**
     * @param string $title
     * @return string lowercase letters, digits and dashes, always starting with a letter
     */
    public static function makeSlug($title)
    {
        $slug = Post::makeSlug($title);

        return preg_match('~^[a-z]~', $slug) ? $slug : 'k-' . $slug;
    }

    /**
     * @return \yii\db\ActiveQuery the ordered categories
     */
    public static function findOrdered()
    {
        return self::find()->orderBy(['sort' => SORT_ASC, 'title' => SORT_ASC]);
    }

    /**
     * @return KnowledgeArticlesQuery
     */
    public function getArticles()
    {
        return $this->hasMany(KnowledgeArticle::class, ['category_id' => 'id'])->ordered();
    }

    /**
     * @return bool whether it has no articles, deleted ones included (they keep their category for a restore)
     */
    public function isEmpty()
    {
        return !KnowledgeArticle::find()->withDeleted()->where(['category_id' => $this->id])->exists();
    }

    /**
     * @param bool|string $scheme see Url::to()
     * @return string
     */
    public function getUrl($scheme = false)
    {
        return Url::to(['/knowledge/category', 'slug' => $this->slug], $scheme);
    }
}
