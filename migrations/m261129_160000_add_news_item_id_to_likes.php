<?php

use yii\db\Migration;

/**
 * Likes of news items that have no likeable subject of their own (earned badges, single or grouped), see
 * NewsType::acceptsLikes() and README-hirek.md. A second target of the likes next to post_id, with the same column
 * in the notifications (about the likes) and the activities. RESTRICT like the comments under news items: a liked
 * item is kept by `php yii news/rebuild`.
 */
class m261129_160000_add_news_item_id_to_likes extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->addColumn('likes', 'news_item_id', $this->integer());
        $this->addForeignKey('fk_likes_news_item_id_news_items_id', 'likes', 'news_item_id', 'news_items', 'id', 'RESTRICT', 'CASCADE');
        $this->createIndex('uq_likes_user_id_news_item_id', 'likes', ['user_id', 'news_item_id'], true);
        $this->createIndex('idx_likes_news_item_id', 'likes', 'news_item_id');
        $this->execute('ALTER TABLE likes DROP CONSTRAINT chk_likes_target');
        $this->execute('ALTER TABLE likes ADD CONSTRAINT chk_likes_target CHECK (num_nonnulls(post_id, news_item_id) = 1)');

        $this->addColumn('notifications', 'news_item_id', $this->integer());
        $this->addForeignKey('fk_notifications_news_item_id_news_items_id', 'notifications', 'news_item_id', 'news_items', 'id', 'CASCADE', 'CASCADE');
        $this->createIndex('idx_notifications_user_id_news_item_id_type', 'notifications', ['user_id', 'news_item_id', 'type'], true);
        $this->execute('ALTER TABLE notifications DROP CONSTRAINT chk_notifications_subject');
        $this->execute('ALTER TABLE notifications ADD CONSTRAINT chk_notifications_subject CHECK (num_nonnulls(comment_id, badge_id, post_id, news_item_id) = 1)');

        $this->addColumn('activities', 'news_item_id', $this->integer());
        $this->addForeignKey('fk_activities_news_item_id_news_items_id', 'activities', 'news_item_id', 'news_items', 'id', 'SET NULL', 'CASCADE');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropForeignKey('fk_activities_news_item_id_news_items_id', 'activities');
        $this->dropColumn('activities', 'news_item_id');

        $this->delete('notifications', ['not', ['news_item_id' => null]]);
        $this->execute('ALTER TABLE notifications DROP CONSTRAINT chk_notifications_subject');
        $this->execute('ALTER TABLE notifications ADD CONSTRAINT chk_notifications_subject CHECK (num_nonnulls(comment_id, badge_id, post_id) = 1)');
        $this->dropColumn('notifications', 'news_item_id');

        $this->delete('likes', ['not', ['news_item_id' => null]]);
        $this->execute('ALTER TABLE likes DROP CONSTRAINT chk_likes_target');
        $this->execute('ALTER TABLE likes ADD CONSTRAINT chk_likes_target CHECK (num_nonnulls(post_id) = 1)');
        $this->dropColumn('likes', 'news_item_id');
    }
}
