<?php

namespace app\components\news;

use app\components\news\types\SkyEventNow;
use app\components\news\types\SkyEventWarning;
use app\models\NewsItem;
use app\models\SkyEvent;

/**
 * The news items of a SkyEvent: a warning on the morning of the day (WARNING_HOUR, or the day before if the event is
 * that early) and one at the time of the event.
 */
class SkyEventNews
{
    /** The warning is shown at this hour of the day of the event (Budapest time) */
    const WARNING_HOUR = 8;

    const SUBJECT = 'sky_event';

    /**
     * @param int $eventTime unix timestamp
     * @return int unix timestamp of the warning
     */
    public static function getWarningTime($eventTime)
    {
        $morning = strtotime(date('Y-m-d', $eventTime) . sprintf(' %02d:00:00', self::WARNING_HOUR));

        return $eventTime > $morning ? $morning : strtotime('-1 day', $morning);
    }

    /**
     * Makes or updates the items of an event after it is saved. A warning that is already out stays where it is; one
     * whose time is gone is shown now; an event that is over gets no warning.
     *
     * @param SkyEvent $event
     * @throws \yii\db\Exception if an item can not be saved
     */
    public static function sync(SkyEvent $event)
    {
        $now = time();
        $eventTime = strtotime($event->event_at);

        self::save(SkyEventNow::KEY, $event, $event->event_at);

        $warning = self::find(SkyEventWarning::KEY, $event);
        if ($eventTime <= $now) {
            if ($warning !== null && strtotime($warning->published_at) > $now) {
                $warning->delete();
            }

            return;
        }

        $warningTime = self::getWarningTime($eventTime);
        if ($warningTime <= $now) {
            $isOut = $warning !== null && strtotime($warning->published_at) <= $now;
            $warningTime = $isOut ? strtotime($warning->published_at) : $now;
        }
        self::save(SkyEventWarning::KEY, $event, date('Y-m-d H:i:s', $warningTime));
    }

    /**
     * Removes the items of an event.
     *
     * @param SkyEvent $event
     */
    public static function forget(SkyEvent $event)
    {
        NewsItem::deleteAll(['subject_type' => self::SUBJECT, 'subject_id' => $event->id]);
    }

    /**
     * @param string $type
     * @param SkyEvent $event
     * @return NewsItem|null
     */
    private static function find($type, SkyEvent $event)
    {
        return NewsItem::find()->andWhere(['type' => $type])->ofSubject(self::SUBJECT, $event->id)->one();
    }

    /**
     * @param string $type
     * @param SkyEvent $event
     * @param string $at
     * @throws \yii\db\Exception
     */
    private static function save($type, SkyEvent $event, $at)
    {
        $item = self::find($type, $event) ?? new NewsItem([
            'type' => $type,
            'subject_type' => self::SUBJECT,
            'subject_id' => $event->id,
        ]);
        $item->published_at = $at;

        if (!$item->save()) {
            throw new \yii\db\Exception('A hír mentése nem sikerült.', $item->errors);
        }
    }
}
