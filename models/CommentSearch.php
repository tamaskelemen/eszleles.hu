<?php

namespace app\models;

use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\models\Comment;
use yii\mutex\RetryAcquireTrait;

/**
 * CommentSearch represents the model behind the search form of `app\models\Comment`.
 */
class CommentSearch extends Comment
{
    public $limit;

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'user_id', 'observation_id', 'post_id', 'news_item_id', 'limit'], 'integer'],
            [['created_at', 'comment'], 'safe'],
        ];
    }

    /**
     * @param $limit
     * @return $this
     */
    public function setLimit($limit)
    {
        $this->limit = $limit;
        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function scenarios()
    {
        // bypass scenarios() implementation in the parent class
        return Model::scenarios();
    }

    /**
     * Creates data provider instance with search query applied
     *
     * @param array $params
     *
     * @return ActiveDataProvider
     */
    public function search($params = [])
    {
        $query = Comment::find()->with(['user', 'observation.thumbnail', 'post.user', 'newsItem.user']);

        // add conditions that should always apply here

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'sort'=> [
                'defaultOrder' => [
                    'created_at' => SORT_DESC,
                ]
            ],
        ]);

        $this->load($params);

        if (!$this->validate()) {
            // uncomment the following line if you do not want to return any records when validation fails
            // $query->where('0=1');
            return $dataProvider;
        }

        // grid filtering conditions
        $query->andFilterWhere([
            'id' => $this->id,
            'user_id' => $this->user_id,
            'observation_id' => $this->observation_id,
            'post_id' => $this->post_id,
            'news_item_id' => $this->news_item_id,
            'created_at' => $this->created_at,
        ]);

        $query->limit = $this->limit;
        $query->andFilterWhere(['ilike', 'comment', $this->comment]);

        return $dataProvider;
    }

    /**
     * Creates data provider instance with the first level comments only, the replies are available through them
     *
     * @return ActiveDataProvider
     */
    public function searchThreads()
    {
        $dataProvider = $this->search();
        $dataProvider->query->firstLevel()->with('replies.user');
        // notifications link to the comments, all of them should be on the page
        $dataProvider->pagination = false;

        return $dataProvider;
    }
}