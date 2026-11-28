<?php

namespace app\components\news\types;

use app\components\MoonPhases;
use app\components\news\NewsType;
use app\components\news\NewsTypes;
use app\models\NewsItem;
use yii\db\Expression;

/**
 * A main phase of the Moon, shown at its exact time. The items are made ahead by `php yii news/moon`, see
 * MoonPhases. Payload: `phase` (MoonPhases::*), `time` (unix timestamp).
 */
class MoonPhase extends NewsType
{
    const KEY = 'moon_phase';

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
        return 'Holdfázis';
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
    public function isShown(NewsItem $item)
    {
        return isset(MoonPhases::getNames()[$item->getPayloadValue('phase')]);
    }

    /**
     * Adds the phases of a period that are not in the feed yet.
     *
     * @param int $from unix timestamp
     * @param int $to unix timestamp
     * @return int number of the new items
     * @throws \yii\db\Exception if an item can not be saved
     */
    public static function recordBetween($from, $to)
    {
        $count = 0;

        foreach (MoonPhases::between($from, $to) as $phase) {
            // by the moment, not the local time: that depends on the daylight saving rules of the time zone
            $exists = NewsItem::find()
                ->andWhere(['type' => self::KEY])
                ->andWhere(new Expression("payload->>'time' = :time", [':time' => (string)$phase['time']]))
                ->exists();
            if ($exists) {
                continue;
            }

            $item = new NewsItem([
                'type' => self::KEY,
                'published_at' => date('Y-m-d H:i:s', $phase['time']),
                'payload' => ['phase' => $phase['phase'], 'time' => $phase['time']],
            ]);
            if (!$item->save()) {
                throw new \yii\db\Exception('A hír mentése nem sikerült.', $item->errors);
            }
            $count++;
        }

        return $count;
    }
}
