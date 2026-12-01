<?php

namespace app\models;

use yii\db\Expression;

/**
 * This is the ActiveQuery class for [[KnowledgeArticle]].
 *
 * @see KnowledgeArticle
 */
class KnowledgeArticlesQuery extends \yii\db\ActiveQuery
{
    use SoftDeleteQuery;

    /** @var string the accented letters of the search and what they become; the capitals too, lower() of the
     * database may leave them (C locale) */
    const ACCENTED = 'áéíóöőúüűÁÉÍÓÖŐÚÜŰ';
    const UNACCENTED = 'aeiooouuuaeiooouuu';

    /**
     * {@inheritdoc}
     * @return KnowledgeArticle[]|array
     */
    public function all($db = null)
    {
        return parent::all($db);
    }

    /**
     * {@inheritdoc}
     * @return KnowledgeArticle|array|null
     */
    public function one($db = null)
    {
        return parent::one($db);
    }

    /**
     * @param int $id
     * @return KnowledgeArticlesQuery
     */
    public function ofId($id)
    {
        return $this->andWhere(['knowledge_articles.id' => $id]);
    }

    /**
     * @param int $categoryId
     * @return KnowledgeArticlesQuery
     */
    public function ofCategory($categoryId)
    {
        return $this->andWhere(['knowledge_articles.category_id' => $categoryId]);
    }

    /**
     * @return KnowledgeArticlesQuery
     */
    public function ordered()
    {
        return $this->orderBy(['knowledge_articles.sort' => SORT_ASC, 'knowledge_articles.title' => SORT_ASC]);
    }

    /**
     * @return KnowledgeArticlesQuery
     */
    public function latestFirst()
    {
        return $this->orderBy(['knowledge_articles.updated_at' => SORT_DESC, 'knowledge_articles.id' => SORT_DESC]);
    }

    /**
     * The articles with every word of the text in the title, the summary or the text, regardless of case and accents;
     * the ones with a word in the title come first.
     *
     * @param string $text
     * @return KnowledgeArticlesQuery
     */
    public function search($text)
    {
        $words = preg_split('~\s+~u', self::normalize($text), -1, PREG_SPLIT_NO_EMPTY);
        $title = self::normalizedColumn('knowledge_articles.title');
        $all = self::normalizedColumn(
            "knowledge_articles.title || ' ' || coalesce(knowledge_articles.summary, '') || ' ' || "
            . "regexp_replace(knowledge_articles.body, '<[^>]+>', ' ', 'g')"
        );

        $inTitle = [];
        $params = [];
        foreach (array_values($words) as $i => $word) {
            $param = ':kw' . $i;
            $params[$param] = '%' . strtr($word, ['%' => '\%', '_' => '\_', '\\' => '\\\\']) . '%';
            $this->andWhere(new Expression("$all LIKE $param", [$param => $params[$param]]));
            $inTitle[] = "$title LIKE $param";
        }

        if ($inTitle === []) {
            return $this->andWhere('false');
        }

        // the parameters are bound by the conditions above; given here too, Yii would rename them
        return $this->orderBy([
            new Expression('(' . implode(' AND ', $inTitle) . ') DESC'),
            'knowledge_articles.title' => SORT_ASC,
        ]);
    }

    /**
     * @param string $text
     * @return string lowercase without the Hungarian accents
     */
    public static function normalize($text)
    {
        $text = mb_strtolower(trim((string)$text), 'UTF-8');
        // the capitals are lowercase by now, only the first half is needed
        $accented = mb_substr(self::ACCENTED, 0, 9, 'UTF-8');

        return strtr($text, array_combine(
            preg_split('//u', $accented, -1, PREG_SPLIT_NO_EMPTY),
            str_split(substr(self::UNACCENTED, 0, 9))
        ));
    }

    /**
     * @param string $sql
     * @return string the SQL of the text lowercase without the Hungarian accents
     */
    private static function normalizedColumn($sql)
    {
        return "translate(lower($sql), '" . self::ACCENTED . "', '" . self::UNACCENTED . "')";
    }
}
