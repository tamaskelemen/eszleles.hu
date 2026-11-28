<?php

namespace app\components\news\types;

use app\components\news\NewsType;
use app\components\news\NewsTypes;
use app\models\NewsItem;
use app\models\SkyEvent;

/**
 * A celestial event added by the admin, at its time. See SkyEventNews, the subject is the SkyEvent.
 */
class SkyEventNow extends NewsType
{
    const KEY = 'sky_event';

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
        return 'Égi esemény';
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
        self::loadEvents($items);
    }

    /**
     * @inheritdoc
     */
    public function isShown(NewsItem $item)
    {
        return $item->subject !== null;
    }

    /**
     * Fills the subject of the items with their SkyEvent.
     *
     * @param NewsItem[] $items
     */
    public static function loadEvents(array $items)
    {
        $ids = array_map(function (NewsItem $item) {
            return $item->subject_id;
        }, $items);
        $events = SkyEvent::find()->andWhere(['id' => array_unique($ids)])->indexBy('id')->all();

        foreach ($items as $item) {
            $item->subject = $events[$item->subject_id] ?? null;
        }
    }
}
