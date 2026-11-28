<?php

namespace app\components\news\types;

use app\components\news\NewsTypes;

/**
 * An announcement of the admin. An internal one is members only (NewsItem::$members_only).
 */
class Announcement extends PostType
{
    const KEY = 'announcement';

    /**
     * @inheritdoc
     */
    public function getKey()
    {
        return self::KEY;
    }

    /**
     * @inheritdoc
     */
    public function getLabel()
    {
        return 'Közlemény';
    }

    /**
     * @inheritdoc
     */
    public function getGroup()
    {
        return NewsTypes::GROUP_ANNOUNCEMENT;
    }
}
