<?php

use yii\db\Migration;

/**
 * Adds the columns `email_confirmed_at` and `email_confirm_token` to table `{{%users}}`.
 *
 * The users registered with a password must confirm their address before they can log in, see EmailConfirmation.
 * Everyone registered before is taken as confirmed: the imported users got in with a password reset link anyway.
 */
class m261128_180000_add_email_confirmation_to_users extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->addColumn('users', 'email_confirmed_at', $this->timestamp());
        $this->addColumn('users', 'email_confirm_token', $this->string());
        $this->createIndex('idx_users_email_confirm_token', 'users', 'email_confirm_token', true);

        $this->update('users', ['email_confirmed_at' => new \yii\db\Expression('COALESCE(created_at, NOW())')]);
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropIndex('idx_users_email_confirm_token', 'users');
        $this->dropColumn('users', 'email_confirm_token');
        $this->dropColumn('users', 'email_confirmed_at');
    }
}
