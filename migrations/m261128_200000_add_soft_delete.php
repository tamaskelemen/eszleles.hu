<?php

use yii\db\Migration;

/**
 * Adds `deleted_at` and `deleted_by` to the observations, comments and posts: they are never deleted from the
 * database, only marked deleted (see models/SoftDelete.php) and left out of every query.
 *
 * The foreign keys that deleted posts and comments with a user, a post or a parent comment are changed to RESTRICT,
 * so the database refuses that too.
 */
class m261128_200000_add_soft_delete extends Migration
{
    const TABLES = ['observations', 'comments', 'posts'];

    /** name => [table, column, referenced table] of the foreign keys that were ON DELETE CASCADE */
    const CASCADES = [
        'fk_posts_user_id_users_id' => ['posts', 'user_id', 'users'],
        'fk_comments_post_id_posts_id' => ['comments', 'post_id', 'posts'],
        'fk_comments_parent_id_comments_id' => ['comments', 'parent_id', 'comments'],
    ];

    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        foreach (self::TABLES as $table) {
            $this->addColumn($table, 'deleted_at', $this->timestamp());
            $this->addColumn($table, 'deleted_by', $this->integer());
            $this->addForeignKey("fk_{$table}_deleted_by_users_id", $table, 'deleted_by', 'users', 'id', 'SET NULL', 'CASCADE');
        }

        foreach (self::CASCADES as $name => [$table, $column, $refTable]) {
            $this->dropForeignKey($name, $table);
            $this->addForeignKey($name, $table, $column, $refTable, 'id', 'RESTRICT', 'CASCADE');
        }
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        foreach (self::CASCADES as $name => [$table, $column, $refTable]) {
            $this->dropForeignKey($name, $table);
            $this->addForeignKey($name, $table, $column, $refTable, 'id', 'CASCADE', 'CASCADE');
        }

        foreach (self::TABLES as $table) {
            $this->dropForeignKey("fk_{$table}_deleted_by_users_id", $table);
            $this->dropColumn($table, 'deleted_by');
            $this->dropColumn($table, 'deleted_at');
        }
    }
}
