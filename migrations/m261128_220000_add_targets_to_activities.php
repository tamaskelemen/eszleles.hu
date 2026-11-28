<?php

use yii\db\Migration;

/**
 * Adds `post_id`, `comment_id` and `target_user_id` to table `{{%activities}}`, next to `observation_id`: what an
 * activity is about, and whom an admin's action is about (e.g. a reactivated account).
 */
class m261128_220000_add_targets_to_activities extends Migration
{
    const COLUMNS = ['post_id' => 'posts', 'comment_id' => 'comments', 'target_user_id' => 'users'];

    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        foreach (self::COLUMNS as $column => $table) {
            $this->addColumn('activities', $column, $this->integer());
            $this->addForeignKey("fk_activities_{$column}_{$table}_id", 'activities', $column, $table, 'id', 'SET NULL', 'CASCADE');
        }
        $this->createIndex('idx_activities_target_user_id_id', 'activities', ['target_user_id', 'id']);
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropIndex('idx_activities_target_user_id_id', 'activities');
        foreach (self::COLUMNS as $column => $table) {
            $this->dropForeignKey("fk_activities_{$column}_{$table}_id", 'activities');
            $this->dropColumn('activities', $column);
        }
    }
}
