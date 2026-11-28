<?php

use yii\db\Migration;

/**
 * Adds the columns `width` and `height` to table `{{%images}}`.
 *
 * They are known for the medium size (Image::SIZE_MEDIUM) only, so a page can reserve its place before it is loaded.
 */
class m261128_120000_add_dimensions_to_images extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->addColumn('images', 'width', $this->integer());
        $this->addColumn('images', 'height', $this->integer());
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropColumn('images', 'height');
        $this->dropColumn('images', 'width');
    }
}
