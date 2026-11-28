<?php

use yii\db\Migration;

/**
 * Adds `deactivated_at` to table `{{%users}}`: a user can deactivate the account (User::deactivate()). Nothing is
 * deleted, the personal data is only hidden by the model and the user can not log in.
 */
class m261128_210000_add_deactivated_at_to_users extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->addColumn('users', 'deactivated_at', $this->timestamp());
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropColumn('users', 'deactivated_at');
    }
}
