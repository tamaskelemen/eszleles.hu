<?php

namespace app\components\radio;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Yii;
use yii\db\Query;

/**
 * The hourly meteor counts of the radio stations (`radio_meteor_counts`, all times in UT), see README-radiometeor.md.
 * The hours are strings "YYYY-MM-DD HH:00:00" in UT everywhere in PHP.
 */
class RadioCounts
{
    /** The most days one data request may ask for */
    const MAX_DAYS = 400;

    /** The most hours one upload may send (more than a year) */
    const MAX_HOURS = 10000;

    /** The highest count accepted for an hour */
    const MAX_COUNT = 100000;

    /**
     * Reads an RMOB .dat file: lines of "YYYYMMDDHH , HH , count". Negative counts (missing data in RMOB) are left
     * out.
     * @param string $content
     * @param string[] $errors the lines it could not read, by line number (1-based)
     * @return int[] counts by hour
     */
    public static function parseRmob(string $content, array &$errors = []): array
    {
        $counts = [];

        foreach (preg_split('/\R/', $content) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (!preg_match('/^\s*(\d{10})\s*,\s*\d{1,2}\s*,\s*(-?\d+)\s*$/', $line, $m)) {
                $errors[$i + 1] = 'Nem RMOB sor: "YYYYMMDDHH , HH , darab" kell.';
                continue;
            }
            $hour = self::parseHour($m[1]);
            if ($hour === null) {
                $errors[$i + 1] = 'Hibás időpont: ' . $m[1];
                continue;
            }
            if ((int)$m[2] >= 0) {
                $counts[$hour] = (int)$m[2];
            }
        }

        return $counts;
    }

    /**
     * Reads the counts of a JSON upload: `[{"hour": "2026-09-01T00:00:00Z", "count": 253}, ...]`.
     * @param array $items
     * @param string[] $errors the items it could not read, by index (0-based)
     * @return int[] counts by hour
     */
    public static function parseItems(array $items, array &$errors = []): array
    {
        $counts = [];

        foreach (array_values($items) as $i => $item) {
            if (!is_array($item) || !isset($item['hour'], $item['count'])) {
                $errors[$i] = 'Minden elemben kell "hour" és "count".';
                continue;
            }
            $hour = is_string($item['hour']) ? self::parseHour($item['hour']) : null;
            if ($hour === null) {
                $errors[$i] = 'Hibás időpont, egész óra kell, pl. "2026-09-01T13:00:00Z".';
                continue;
            }
            if (!is_int($item['count']) || $item['count'] < 0 || $item['count'] > self::MAX_COUNT) {
                $errors[$i] = 'A "count" 0 és ' . self::MAX_COUNT . ' közötti egész szám legyen.';
                continue;
            }
            $counts[$hour] = $item['count'];
        }

        return $counts;
    }

    /**
     * @param string $value "YYYYMMDDHH" (UT) or an ISO 8601 time of a whole hour with a time zone (Z or an offset)
     * @return string|null the hour in UT, null if it is not a whole hour
     */
    public static function parseHour(string $value): ?string
    {
        $utc = new DateTimeZone('UTC');

        if (preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})$/', $value, $m)) {
            if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[4] > 23) {
                return null;
            }
            return "$m[1]-$m[2]-$m[3] $m[4]:00:00";
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', $value)) {
            return null;
        }
        try {
            $time = (new DateTimeImmutable($value))->setTimezone($utc);
        } catch (Exception $e) {
            return null;
        }
        if ($time->format('i:s.u') !== '00:00.000000') {
            return null;
        }

        return $time->format('Y-m-d H:00:00');
    }

    /**
     * Inserts the counts of a station, replacing the ones of the same hours.
     * @param int $stationId
     * @param int[] $counts by hour
     * @return int the number of hours saved
     */
    public static function save(int $stationId, array $counts): int
    {
        $saved = 0;

        foreach (array_chunk($counts, 1000, true) as $chunk) {
            $values = [];
            $params = [':station' => $stationId];
            $i = 0;

            foreach ($chunk as $hour => $count) {
                $values[] = "(:station, :h$i::timestamp AT TIME ZONE 'UTC', :c$i, now())";
                $params[":h$i"] = $hour;
                $params[":c$i"] = (int)$count;
                $i++;
            }

            $saved += Yii::$app->db->createCommand('INSERT INTO radio_meteor_counts (station_id, hour, count, updated_at) VALUES '
                . implode(', ', $values)
                . ' ON CONFLICT (station_id, hour) DO UPDATE SET count = EXCLUDED.count, updated_at = now()', $params)->execute();
        }

        return $saved;
    }

    /**
     * The numbers of some stations for the lists.
     * @param int[] $stationIds
     * @return array by station id: ['first' => 'YYYY-MM-DD', 'last' => 'YYYY-MM-DD', 'lastHour' => 'YYYY-MM-DD HH:00:00',
     * 'hours' => int, 'last24' => int|null (the sum of the last 24 hours with data)]; no key for a station without data
     */
    public static function getStats(array $stationIds): array
    {
        if (!$stationIds) {
            return [];
        }

        $rows = (new Query())
            ->select([
                'station_id',
                'first' => "to_char(min(hour) AT TIME ZONE 'UTC', 'YYYY-MM-DD')",
                'last' => "to_char(max(hour) AT TIME ZONE 'UTC', 'YYYY-MM-DD')",
                'lastHour' => "to_char(max(hour) AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:00:00')",
                'hours' => 'count(*)',
            ])
            ->from('radio_meteor_counts')
            ->where(['station_id' => $stationIds])
            ->groupBy('station_id')
            ->all();

        $stats = [];
        foreach ($rows as $row) {
            $stats[(int)$row['station_id']] = [
                'first' => $row['first'],
                'last' => $row['last'],
                'lastHour' => $row['lastHour'],
                'hours' => (int)$row['hours'],
                'last24' => null,
            ];
        }

        // the 24 hours before the last one with data (a station that stopped still shows its last day)
        $sums = (new Query())
            ->select(['c.station_id', 'sum' => 'sum(c.count)'])
            ->from(['c' => 'radio_meteor_counts'])
            ->innerJoin(['m' => (new Query())
                ->select(['station_id', 'last' => 'max(hour)'])
                ->from('radio_meteor_counts')
                ->where(['station_id' => $stationIds])
                ->groupBy('station_id')], 'm.station_id = c.station_id')
            ->where("c.hour > m.last - interval '24 hours'")
            ->groupBy('c.station_id')
            ->all();
        foreach ($sums as $row) {
            $stats[(int)$row['station_id']]['last24'] = (int)$row['sum'];
        }

        return $stats;
    }

    /**
     * The counts of whole days, 24 per day, null for the hours without data.
     * @param int $stationId
     * @param string $from first day, YYYY-MM-DD
     * @param string $to last day, YYYY-MM-DD (cut to MAX_DAYS)
     * @return array ['from' => 'YYYY-MM-DD', 'days' => int, 'counts' => (int|null)[]]
     */
    public static function getDays(int $stationId, string $from, string $to): array
    {
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable($from, $utc);
        $end = new DateTimeImmutable($to, $utc);
        $days = max(0, min(self::MAX_DAYS, (int)$start->diff($end)->format('%r%a') + 1));
        $counts = array_fill(0, $days * 24, null);

        if ($days > 0) {
            $rows = (new Query())
                ->select(['h' => "floor(extract(epoch FROM hour - :start::timestamp AT TIME ZONE 'UTC') / 3600)", 'count'])
                ->from('radio_meteor_counts')
                ->where(['station_id' => $stationId])
                ->andWhere("hour >= :start::timestamp AT TIME ZONE 'UTC'")
                ->andWhere("hour < (:start::timestamp + make_interval(days => :days)) AT TIME ZONE 'UTC'")
                ->addParams([':start' => $start->format('Y-m-d'), ':days' => $days])
                ->all();

            foreach ($rows as $row) {
                $counts[(int)$row['h']] = (int)$row['count'];
            }
        }

        return ['from' => $start->format('Y-m-d'), 'days' => $days, 'counts' => $counts];
    }

    /**
     * The counts of a station as a list of hours, for the API.
     * @param int $stationId
     * @param string $from first hour (UT)
     * @param string $to last hour (UT)
     * @return array [['hour' => ISO 8601, 'count' => int], ...] by time
     */
    public static function getHours(int $stationId, string $from, string $to): array
    {
        $rows = (new Query())
            ->select(['hour' => "to_char(hour AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:00:00\"Z\"')", 'count'])
            ->from('radio_meteor_counts')
            ->where(['station_id' => $stationId])
            ->andWhere("hour >= :from::timestamp AT TIME ZONE 'UTC'", [':from' => $from])
            ->andWhere("hour <= :to::timestamp AT TIME ZONE 'UTC'", [':to' => $to])
            ->orderBy(['hour' => SORT_ASC])
            ->limit(self::MAX_HOURS)
            ->all();

        return array_map(function ($row) {
            return ['hour' => $row['hour'], 'count' => (int)$row['count']];
        }, $rows);
    }
}
