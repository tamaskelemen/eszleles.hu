<?php

use yii\db\Migration;

/**
 * Handles the creation of table `{{%posts}}`: the admin's announcements and the blogs of the members, see Post and
 * README-hirek.md (phase 4).
 *
 * Comments get a post_id next to observation_id (exactly one of them is set; later kinds of targets add a column of
 * their own), notifications a post_id for the announcements, and news items a members_only flag for the internal
 * announcements.
 */
class m261128_160000_create_posts_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('posts', [
            'id' => $this->primaryKey(),
            'user_id' => $this->integer()->notNull(),
            // 'blog' or 'announcement'
            'kind' => $this->string(16)->notNull(),
            // false = internal announcement, members only; blogs are always public
            'is_public' => $this->boolean()->notNull()->defaultValue(true),
            'title' => $this->string(160)->notNull(),
            'slug' => $this->string(160)->notNull(),
            // sanitized HTML, see Post::purify()
            'body' => $this->text()->notNull(),
            // a JPEG fitting 1280×1280 under web/uploads/posts, or a picture of the site (migrated articles)
            'image_path' => $this->string(),
            'image_width' => $this->integer(),
            'image_height' => $this->integer(),
            // the id of the article on the old home page (/#egterkep), redirected to the post
            'anchor' => $this->string(64)->unique(),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
            'updated_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
        ]);

        $this->addForeignKey('fk_posts_user_id_users_id', 'posts', 'user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->createIndex('idx_posts_user_id_created_at', 'posts', ['user_id', 'created_at']);
        $this->createIndex('idx_posts_kind_created_at', 'posts', ['kind', 'created_at']);

        $this->addColumn('comments', 'post_id', $this->integer());
        $this->addForeignKey('fk_comments_post_id_posts_id', 'comments', 'post_id', 'posts', 'id', 'CASCADE', 'CASCADE');
        $this->createIndex('idx_comments_post_id', 'comments', 'post_id');
        $this->execute('ALTER TABLE comments ADD CONSTRAINT chk_comments_target CHECK (num_nonnulls(observation_id, post_id) = 1)');

        $this->addColumn('notifications', 'post_id', $this->integer());
        $this->addForeignKey('fk_notifications_post_id_posts_id', 'notifications', 'post_id', 'posts', 'id', 'CASCADE', 'CASCADE');
        $this->createIndex('idx_notifications_user_id_post_id', 'notifications', ['user_id', 'post_id'], true);
        $this->execute('ALTER TABLE notifications DROP CONSTRAINT chk_notifications_subject');
        $this->execute('ALTER TABLE notifications ADD CONSTRAINT chk_notifications_subject CHECK (num_nonnulls(comment_id, badge_id, post_id) = 1)');

        $this->addColumn('news_items', 'members_only', $this->boolean()->notNull()->defaultValue(false));
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropColumn('news_items', 'members_only');

        $this->delete('notifications', ['not', ['post_id' => null]]);
        $this->execute('ALTER TABLE notifications DROP CONSTRAINT chk_notifications_subject');
        $this->execute('ALTER TABLE notifications ADD CONSTRAINT chk_notifications_subject CHECK (num_nonnulls(comment_id, badge_id) = 1)');
        $this->dropColumn('notifications', 'post_id');

        $this->delete('comments', ['not', ['post_id' => null]]);
        $this->execute('ALTER TABLE comments DROP CONSTRAINT chk_comments_target');
        $this->dropColumn('comments', 'post_id');

        $this->delete('news_items', ['subject_type' => 'post']);
        $this->dropTable('posts');
    }
}
