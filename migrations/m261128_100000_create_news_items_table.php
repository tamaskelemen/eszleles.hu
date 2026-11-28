<?php

use yii\db\Migration;

/**
 * Handles the creation of table `{{%news_items}}`.
 *
 * One row is one item of the news feed ("Hírek"), see README-hirek.md. `type` is one of the NewsType classes of
 * NewsTypes::TYPES, `subject_type` / `subject_id` is what the item is about (an observation, a post...). There is no
 * foreign key on the subject on purpose, it can be of any table: whoever deletes a subject deletes its items too.
 */
class m261128_100000_create_news_items_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('news_items', [
            'id' => $this->primaryKey(),
            'type' => $this->string(32)->notNull(),
            // who did it (uploader, new member, author...), null for the sky events
            'user_id' => $this->integer(),
            'subject_type' => $this->string(32),
            'subject_id' => $this->integer(),
            // it is shown from then on, it can be in the future (a scheduled sky event)
            'published_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
            'payload' => 'jsonb',
            // only for the followers of user_id (e.g. a comment)
            'is_personal' => $this->boolean()->notNull()->defaultValue(false),
            // hidden by the admin
            'hidden' => $this->boolean()->notNull()->defaultValue(false),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
        ]);

        $this->addForeignKey('fk_news_items_user_id_users_id', 'news_items', 'user_id', 'users', 'id', 'CASCADE', 'CASCADE');

        // the feed, newest first; the type filters use the second one
        $this->createIndex('idx_news_items_published_at_id', 'news_items', ['published_at', 'id']);
        $this->createIndex('idx_news_items_type_published_at_id', 'news_items', ['type', 'published_at', 'id']);
        $this->createIndex('idx_news_items_subject', 'news_items', ['subject_type', 'subject_id']);
        $this->createIndex('idx_news_items_user_id', 'news_items', ['user_id']);
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('news_items');
    }
}
