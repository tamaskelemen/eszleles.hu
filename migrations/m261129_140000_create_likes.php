<?php

use yii\db\Migration;

/**
 * Likes ("Tetszik"), see README-hirek.md phase 5 and models/Like.php. Like the comments, a like points to its target
 * by one nullable column per kind (only `post_id` for now; later badges, news items...), exactly one of them is set.
 * Observations are never liked.
 *
 * The owner of the target gets one notification per target (`notifications.type = 'like'`, "N embernek tetszik..."),
 * moved to the top at every new like. The unique (user_id, post_id) of the notifications gets the type too, as a post
 * may now have two kinds of notifications (an announcement and its likes).
 */
class m261129_140000_create_likes extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('likes', [
            'id' => $this->primaryKey(),
            'user_id' => $this->integer()->notNull(),
            'post_id' => $this->integer(),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('NOW()'),
        ]);
        $this->addForeignKey('fk_likes_user_id_users_id', 'likes', 'user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKey('fk_likes_post_id_posts_id', 'likes', 'post_id', 'posts', 'id', 'CASCADE', 'CASCADE');
        $this->execute('ALTER TABLE likes ADD CONSTRAINT chk_likes_target CHECK (num_nonnulls(post_id) = 1)');
        $this->createIndex('uq_likes_user_id_post_id', 'likes', ['user_id', 'post_id'], true);
        $this->createIndex('idx_likes_post_id', 'likes', 'post_id');

        $this->dropIndex('idx_notifications_user_id_post_id', 'notifications');
        $this->createIndex('idx_notifications_user_id_post_id_type', 'notifications', ['user_id', 'post_id', 'type'], true);
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->delete('notifications', ['type' => 'like']);
        $this->dropIndex('idx_notifications_user_id_post_id_type', 'notifications');
        $this->createIndex('idx_notifications_user_id_post_id', 'notifications', ['user_id', 'post_id'], true);
        $this->dropTable('likes');
    }
}
