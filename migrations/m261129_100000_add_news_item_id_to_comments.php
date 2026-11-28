<?php

use yii\db\Migration;

/**
 * Comments under news items that have no commentable subject of their own (a new member, earned badges), see
 * NewsType::acceptsComments() and README-hirek.md. A third target of the comments next to observation_id and post_id,
 * exactly one of them is set. RESTRICT like the other targets: comments are never deleted (SoftDelete), so neither is
 * an item with comments (`php yii news/rebuild` keeps them).
 */
class m261129_100000_add_news_item_id_to_comments extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->addColumn('comments', 'news_item_id', $this->integer());
        $this->addForeignKey('fk_comments_news_item_id_news_items_id', 'comments', 'news_item_id', 'news_items', 'id', 'RESTRICT', 'CASCADE');
        $this->createIndex('idx_comments_news_item_id', 'comments', 'news_item_id');
        $this->execute('ALTER TABLE comments DROP CONSTRAINT chk_comments_target');
        $this->execute('ALTER TABLE comments ADD CONSTRAINT chk_comments_target CHECK (num_nonnulls(observation_id, post_id, news_item_id) = 1)');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        if ((new \yii\db\Query())->from('comments')->where(['not', ['news_item_id' => null]])->exists($this->db)) {
            throw new \yii\base\NotSupportedException('There are comments under news items, they are never deleted.');
        }

        $this->execute('ALTER TABLE comments DROP CONSTRAINT chk_comments_target');
        $this->execute('ALTER TABLE comments ADD CONSTRAINT chk_comments_target CHECK (num_nonnulls(observation_id, post_id) = 1)');
        $this->dropColumn('comments', 'news_item_id');
    }
}
