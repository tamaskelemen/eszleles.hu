<?php

namespace app\components\news\types;

use app\components\news\NewsType;
use app\components\news\NewsTypes;
use app\models\NewsItem;

/**
 * The warning of a celestial event added by the admin, on the morning of its day. See SkyEventNews, the subject is
 * the SkyEvent.
 */
class SkyEventWarning extends NewsType
{
    const KEY = 'sky_event_warning';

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
        return 'Égi esemény előzetese';
    }

    /**
     * @inheritdoc
     */
    public function getGroup()
    {
        return NewsTypes::GROUP_SKY;
    }

    /**
     * @inheritdoc
     */
    public function prepare(array $items)
    {
        SkyEventNow::loadEvents($items);
    }

    /**
     * @inheritdoc
     */
    public function isShown(NewsItem $item)
    {
        return $item->subject !== null;
    }
}
