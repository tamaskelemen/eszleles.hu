<?php

namespace app\components\discoveries\variable;

use app\models\science\AavsoObservation;
use app\models\science\VariableMeasurement;
use app\models\science\VariableStar;
use Yii;
use yii\db\Expression;

/**
 * The observations of the AAVSO International Database around our measurements of a star, to compare them on the
 * zoomable chart of the star page (`web/js/light-curve-compare.js`). AAVSO's old web pages (WebObs, VSX) are behind a
 * Cloudflare challenge; the new API (`apps.aavso.org/v2/api`) is not, but it needs the token of an AAVSO account:
 * `params['aavsoToken']` (config/params_local.php, gitignored).
 *
 * The observations are kept (`science.aavso_observations`, by AAVSO id) and the star remembers the time span already
 * fetched (`variable_stars.aavso_from_jd` / `aavso_to_jd`), so AAVSO is asked only for what is not there yet: nothing
 * when the window is covered, else the part before and after the covered span. A span with more rows than one view may
 * fetch (PAGE_BUDGET) is completed by the next views (the API gives the newest first); so is one cut by an error (the
 * pages received count). After a failure AAVSO is not asked for FAILURE_PAUSE seconds, or its Retry-After when
 * throttled (429). Observations sent to AAVSO late, after their day was fetched, are not seen.
 */
class Aavso
{
    const API = 'https://apps.aavso.org/v2/api/observations/photometry/';

    /** the rows of a page: fixed by the API (page_size, limit are ignored) */
    const PAGE_SIZE = 10;
    /**
     * pages fetched at most in one view of a star (the newest first); the rest in the next views. AAVSO throttles: after
     * ~350 requests in an hour it answered 429 with a Retry-After of ~30 min (2026-12-03)
     */
    const PAGE_BUDGET = 100;
    /** pages asked at once (200 requests in 9 s without a refusal on 2026-12-03) */
    const PARALLEL = 5;
    const TIMEOUT = 20;
    /** seconds without asking again after a failure (or AAVSO's Retry-After when longer) */
    const FAILURE_PAUSE = 600;

    /** the margin around our measurements, days: twice the period, between these */
    const MIN_PAD = 30;
    const MAX_PAD = 400;

    /** the band codes of the API as AAVSO's band names (the API's enum), the rest stay as they come */
    const BANDS = [
        '0' => 'Vis.', '1' => '?', '2' => 'V', '3' => 'B', '4' => 'R', '5' => 'I', '6' => 'O', '7' => 'U', '8' => 'CV',
        '9' => 'CR', '10' => 'RJ', '11' => 'IJ', '13' => 'HA', '14' => 'HAC', '21' => 'Blue', '22' => 'Green',
        '23' => 'Red', '24' => 'Yellow', '26' => 'K', '27' => 'H', '28' => 'J', '29' => 'SZ', '30' => 'STU',
        '31' => 'STV', '32' => 'STB', '33' => 'STY', '34' => 'STHBW', '35' => 'STHBN', '40' => 'SU', '41' => 'SG',
        '42' => 'SR', '43' => 'SI', '44' => 'ZS', '45' => 'Y', '50' => 'TB', '51' => 'TG', '52' => 'TR',
        '55' => 'MA', '56' => 'MB', '57' => 'MI',
    ];

    const STATUS_OK = 'ok';
    const STATUS_NO_TOKEN = 'no_token';
    const STATUS_ERROR = 'error';

    public static function isConfigured(): bool
    {
        return (string)(Yii::$app->params['aavsoToken'] ?? '') !== '';
    }

    /**
     * The JD window to ask: our measurements with a margin (twice the period, MIN_PAD–MAX_PAD days), not after today.
     * @param VariableMeasurement[] $measurements
     * @return float[]|null from, to; null without a dated measurement
     */
    public static function window(VariableStar $star, array $measurements): ?array
    {
        $jds = [];
        foreach ($measurements as $m) {
            if ($m->jd !== null) {
                $jds[] = (float)$m->jd;
            }
        }
        if (!$jds) {
            return null;
        }
        $pad = min(self::MAX_PAD, max(self::MIN_PAD, 2 * (float)$star->period));
        $now = LightCurve::toJd(time());
        return [floor(min($jds) - $pad), min(ceil(max($jds) + $pad), ceil($now))];
    }

    /**
     * The stored observations of the window, after fetching the part of it not fetched yet.
     * @return array status (STATUS_*), observations (jd, mag, err, band, limit, obscode), truncated (a part of the
     * window is not fetched yet), error (a Hungarian message), from, to (JD), fetched (rows asked from AAVSO now)
     */
    public static function observations(VariableStar $star, float $fromJd, float $toJd): array
    {
        $error = null;
        $fetched = 0;
        $isCovered = function () use ($star, $fromJd, $toJd) {
            return $star->aavso_from_jd !== null && $star->aavso_from_jd <= $fromJd && $star->aavso_to_jd >= $toJd;
        };
        if (self::isConfigured() && !$isCovered()) {
            // one pause for every star: AAVSO's throttling is per token
            $pauseKey = 'aavso-pause';
            $error = Yii::$app->cache->get($pauseKey) ?: null;
            if ($error === null) {
                [$error, $fetched, $pause] = self::complete($star, $fromJd, $toJd);
                if ($error !== null) {
                    Yii::$app->cache->set($pauseKey, $error, max(self::FAILURE_PAUSE, $pause));
                }
            }
        }

        $observations = self::stored($star, $fromJd, $toJd);
        $covered = $isCovered();
        if ($star->aavso_from_jd === null && !self::isConfigured()) {
            $status = self::STATUS_NO_TOKEN;
        } else {
            $status = $error !== null && !$observations ? self::STATUS_ERROR : self::STATUS_OK;
        }
        return ['status' => $status, 'observations' => $observations, 'truncated' => !$covered && $status === self::STATUS_OK
            && $star->aavso_from_jd !== null, 'error' => $error, 'from' => $fromJd, 'to' => $toJd, 'fetched' => $fetched];
    }

    /**
     * Fetches the parts of the window not covered yet (after the covered span first, then before it) within
     * PAGE_BUDGET pages, stores them, and widens the covered span of the star.
     * @return array the error (null when none), the rows fetched, the seconds to wait (Retry-After, 0 when none)
     */
    private static function complete(VariableStar $star, float $fromJd, float $toJd): array
    {
        $coveredFrom = $star->aavso_from_jd !== null ? (float)$star->aavso_from_jd : null;
        $coveredTo = $star->aavso_to_jd !== null ? (float)$star->aavso_to_jd : null;
        if ($coveredFrom !== null && $coveredFrom <= $fromJd && $coveredTo >= $toJd) {
            return [null, 0, 0];
        }

        $budget = self::PAGE_BUDGET;
        $fetched = 0;
        $error = null;
        $pause = 0;
        if ($coveredFrom === null || $coveredTo < $fromJd || $coveredFrom > $toJd) {
            // nothing usable yet: the whole window, the newest part first
            $span = self::fetchSpan($star, $fromJd, $toJd, $budget);
            $fetched += $span['rows'];
            [$error, $pause] = [$span['error'], $span['pause']];
            if ($error === null || $span['oldest'] !== null) {
                $coveredFrom = $span['oldest'] ?? $fromJd;
                $coveredTo = $toJd;
            }
        } else {
            // after the covered span: back from the end of the window until it is reached
            $end = $toJd;
            while ($coveredTo < $toJd && $error === null) {
                $span = self::fetchSpan($star, $coveredTo, $end, $budget);
                $fetched += $span['rows'];
                [$error, $pause] = [$span['error'], $span['pause']];
                if ($span['oldest'] === null) {
                    if ($error === null) {
                        $coveredTo = $toJd;
                    }
                } elseif ($error !== null || $budget <= 0 || $span['oldest'] >= $end) {
                    // the gap is too big for this view (or cut): the newest part counts as the covered span from now on
                    $coveredFrom = $span['oldest'];
                    $coveredTo = $toJd;
                } else {
                    $end = $span['oldest'];
                }
            }
            // before the covered span
            if ($coveredFrom > $fromJd && $error === null && $budget > 0) {
                $span = self::fetchSpan($star, $fromJd, $coveredFrom, $budget);
                $fetched += $span['rows'];
                [$error, $pause] = [$span['error'], $span['pause']];
                if ($error === null || $span['oldest'] !== null) {
                    $coveredFrom = $span['oldest'] ?? $fromJd;
                }
            }
        }

        if ($coveredFrom !== $star->aavso_from_jd || $coveredTo !== $star->aavso_to_jd) {
            $star->aavso_from_jd = $coveredFrom;
            $star->aavso_to_jd = $coveredTo;
            $star->aavso_fetched_at = new Expression('now()');
            $star->updateAttributes(['aavso_from_jd', 'aavso_to_jd', 'aavso_fetched_at']);
        }
        return [$error, $fetched, $pause];
    }

    /**
     * Fetches and stores the observations of a span, the newest first, within the page budget.
     * @return array error (null when none), pause (Retry-After seconds), rows (fetched), oldest: the JD from which the
     * span is complete when the budget ran out or an error cut it (null: the whole span is done, or nothing came)
     */
    private static function fetchSpan(VariableStar $star, float $fromJd, float $toJd, int &$budget): array
    {
        $url = self::API . '?' . http_build_query([
            'target' => $star->name,
            'start_date' => gmdate('Y-m-d', (int)LightCurve::toUnix($fromJd)),
            // a day more: whether the end date is in the span is not documented; a repeated row is stored once
            'end_date' => gmdate('Y-m-d', (int)LightCurve::toUnix($toJd + 1)),
        ]);

        // the first page tells the count; the API gives PAGE_SIZE rows a page whatever is asked
        $budget--;
        [$code, $body, $retryAfter] = self::get([$url])[0];
        if ($code === 404) {
            // an unknown star
            return ['error' => null, 'pause' => 0, 'rows' => 0, 'oldest' => null];
        }
        $first = self::decode($code, $body, $retryAfter);
        if (isset($first['error'])) {
            return ['error' => $first['error'], 'pause' => $first['pause'], 'rows' => 0, 'oldest' => null];
        }
        $pages = (int)ceil(($first['count'] ?? 0) / self::PAGE_SIZE);
        $last = min($pages, 1 + max(0, $budget));
        $rows = $first['results'];

        $urls = [];
        for ($page = 2; $page <= $last; $page++) {
            $urls[] = $url . '&page=' . $page;
        }
        $budget -= count($urls);
        $failure = null;
        foreach (array_chunk($urls, self::PARALLEL) as $chunk) {
            foreach (self::get($chunk) as [$code, $body, $retryAfter]) {
                $data = self::decode($code, $body, $retryAfter);
                if (isset($data['error'])) {
                    // the pages before it are kept and count: the span is complete from their oldest row
                    $failure = $data;
                    break 2;
                }
                $rows = array_merge($rows, $data['results']);
            }
        }
        self::store($star, $rows);

        $oldest = null;
        if ($failure !== null || $last < $pages) {
            $jds = array_filter(array_map(function ($row) { return $row['jd_dbl'] ?? null; }, $rows), 'is_numeric');
            $oldest = $jds ? (float)min($jds) : $toJd;
        }
        return ['error' => $failure['error'] ?? null, 'pause' => $failure['pause'] ?? 0, 'rows' => count($rows),
            'oldest' => $oldest];
    }

    /** stores the rows of the API, each AAVSO observation once */
    private static function store(VariableStar $star, array $rows)
    {
        $values = [];
        foreach ($rows as $row) {
            $o = self::observation($row);
            if ($o !== null && isset($row['id'])) {
                $values[] = [(int)$row['id'], $star->id, $o['jd'], $o['mag'], $o['err'], substr($o['band'], 0, 8),
                    $o['limit'], substr($o['obscode'], 0, 16), substr((string)($row['obstype'] ?? ''), 0, 8) ?: null];
            }
        }
        $db = Yii::$app->db;
        foreach (array_chunk($values, 500) as $chunk) {
            $params = [];
            $sql = $db->queryBuilder->batchInsert(AavsoObservation::tableName(), ['id', 'variable_star_id', 'jd',
                'magnitude', 'uncertainty', 'band', 'fainter_than', 'obscode', 'obstype'], $chunk, $params);
            $db->createCommand($sql . ' ON CONFLICT (id) DO NOTHING', $params)->execute();
        }
    }

    /** @return array[] the stored observations of the window as points, by time */
    private static function stored(VariableStar $star, float $fromJd, float $toJd): array
    {
        $rows = AavsoObservation::find()
            ->where(['variable_star_id' => $star->id])
            ->andWhere(['between', 'jd', $fromJd, $toJd])
            ->orderBy(['jd' => SORT_ASC])
            ->asArray()
            ->all();
        return array_map(function ($row) {
            return [
                'jd' => (float)$row['jd'],
                'mag' => (float)$row['magnitude'],
                'err' => $row['uncertainty'] !== null ? (float)$row['uncertainty'] : null,
                'band' => $row['band'],
                'limit' => (bool)$row['fainter_than'],
                'obscode' => (string)$row['obscode'],
            ];
        }, $rows);
    }

    /** @return array the page (count, results) or status, error, pause (seconds) */
    private static function decode(int $code, string $body, int $retryAfter = 0): array
    {
        $data = $code === 200 ? json_decode($body, true) : null;
        if (is_array($data) && isset($data['results']) && is_array($data['results'])) {
            return $data;
        }
        Yii::warning("AAVSO $code: " . substr($body, 0, 300), __METHOD__);
        if ($code === 429) {
            $error = 'Az AAVSO korlátozza a lekérdezéseinket, kb. ' . max(1, (int)ceil($retryAfter / 60))
                . ' perc múlva kérdezzük újra.';
        } elseif ($code === 401 || $code === 403) {
            $error = 'Az AAVSO nem fogadta el a tokent.';
        } else {
            $error = 'Az AAVSO most nem válaszolt' . ($code ? " ($code)" : '') . ', később újra megpróbáljuk.';
        }
        return ['status' => self::STATUS_ERROR, 'error' => $error, 'pause' => $retryAfter];
    }

    /** one row of the API as a point, or null without a usable value */
    private static function observation(array $row): ?array
    {
        $jd = isset($row['jd_dbl']) && is_numeric($row['jd_dbl']) ? (float)$row['jd_dbl'] : null;
        $mag = isset($row['magnitude']) && is_numeric($row['magnitude']) ? (float)$row['magnitude'] : null;
        if ($jd === null || $mag === null) {
            return null;
        }
        $err = isset($row['uncertainty']) && is_numeric($row['uncertainty']) ? (float)$row['uncertainty'] : null;
        return [
            'jd' => $jd,
            'mag' => $mag,
            'err' => $err > 0 ? $err : null,
            'band' => self::BANDS[(string)($row['band'] ?? '')] ?? (string)($row['band'] ?? ''),
            'limit' => !empty($row['fainterthan']),
            'obscode' => (string)($row['obscode'] ?? ''),
        ];
    }

    /**
     * The URLs at once.
     * @param string[] $urls
     * @return array[] per URL: HTTP code (0 when it failed), body, Retry-After (seconds, 0 when none)
     */
    private static function get(array $urls): array
    {
        $multi = curl_multi_init();
        $handles = [];
        $retryAfter = [];
        foreach ($urls as $i => $url) {
            $curl = curl_init($url);
            $retryAfter[$i] = 0;
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => self::TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Token ' . Yii::$app->params['aavsoToken'],
                    'Accept: application/json',
                ],
                CURLOPT_USERAGENT => 'eszleles.hu',
                CURLOPT_HEADERFUNCTION => function ($curl, $header) use (&$retryAfter, $i) {
                    if (preg_match('/^retry-after:\s*(\d+)/i', $header, $m)) {
                        $retryAfter[$i] = (int)$m[1];
                    }
                    return strlen($header);
                },
            ]);
            curl_multi_add_handle($multi, $curl);
            $handles[] = $curl;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi);
            }
        } while ($running && $status === CURLM_OK);

        $results = [];
        foreach ($handles as $i => $curl) {
            $body = curl_multi_getcontent($curl);
            $code = curl_errno($curl) ? 0 : (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $results[] = [$code, (string)$body, $retryAfter[$i]];
            curl_multi_remove_handle($multi, $curl);
            curl_close($curl);
        }
        curl_multi_close($multi);
        return $results;
    }
}
