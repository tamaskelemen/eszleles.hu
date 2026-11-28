<?php

use yii\db\Migration;

/**
 * Handles the creation of table `{{%sky_events}}`.
 *
 * Celestial events added by the admin (a comet at its best, an eclipse...). Each one makes a warning and an "it is
 * now" item in the news feed, see SkyEventNews.
 */
class m261128_140000_create_sky_events_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('sky_events', [
            'id' => $this->primaryKey(),
            'title' => $this->string(120)->notNull(),
            'description' => $this->text(),
            // Budapest time, like every timestamp of the site
            'event_at' => $this->timestamp()->notNull(),
            'link_url' => $this->string(),
            // a JPEG fitting 1280×1280 under web/uploads/events
            'image_path' => $this->string(),
            'image_width' => $this->integer(),
            'image_height' => $this->integer(),
            'created_by' => $this->integer(),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
            'updated_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
        ]);

        $this->addForeignKey('fk_sky_events_created_by_users_id', 'sky_events', 'created_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->createIndex('idx_sky_events_event_at', 'sky_events', 'event_at');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('sky_events');
    }
}
