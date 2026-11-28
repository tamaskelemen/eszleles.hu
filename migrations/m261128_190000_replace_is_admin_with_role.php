<?php

use yii\db\Migration;

/**
 * Replaces `users.is_admin` with `users.role` (see User::ROLE_*), for the moderators between the members and the
 * admins. The user with id 1 is the superadmin (User::SUPERADMIN_ID), always an admin.
 */
class m261128_190000_replace_is_admin_with_role extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->addColumn('users', 'role', $this->string(16)->notNull()->defaultValue('user'));
        $this->update('users', ['role' => 'admin'], ['or', ['is_admin' => true], ['id' => 1]]);
        $this->dropColumn('users', 'is_admin');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->addColumn('users', 'is_admin', $this->boolean()->defaultValue(false));
        $this->update('users', ['is_admin' => true], ['role' => 'admin']);
        $this->dropColumn('users', 'role');
    }
}
