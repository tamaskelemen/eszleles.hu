<?php

namespace app\components\discoveries\variable;

use app\models\science\VariableStar;
use Yii;
use yii\db\Expression;
use yii\db\Query;

/**
 * The ZTF g light curves of the variable stars (README-valtozocsillagok.md). The worker collects them
 * (science/worker/ztf.py, gently: one star at a time) for the stars marked in `variable_stars.ztf_wanted_at`: a new
 * measurement marks its star, `mark()` the ones measured before (`php yii science/ztf`). Here they are only read.
 */
class Ztf
{
    const STATUS_OK = 'ok';
    /** marked, the worker has not got to it yet (or tries again after a failure) */
    const STATUS_WAITING = 'waiting';
    /** given up after failures */
    const STATUS_FAILED = 'failed';
    /** never marked: measured before the collecting started */
    const STATUS_NONE = 'none';

    /**
     * Marks the stars to be fetched by the worker.
     * @param bool $all also the ones fetched before (a refresh); otherwise only the never fetched ones
     * @param int|null $starId only this star
     * @return int the count of the stars marked
     */
    public static function mark(bool $all = false, ?int $starId = null): int
    {
        $measured = (new Query())->from('science.variable_measurements m')
            ->where('m.variable_star_id = s.id AND m.magnitude IS NOT NULL AND NOT m.upper_limit');
        $condition = ['and', ['exists', $measured], ['ztf_wanted_at' => null]];
        if (!$all) {
            $condition[] = ['ztf_fetched_at' => null];
        }
        if ($starId !== null) {
            $condition[] = ['s.id' => $starId];
        }
        $ids = (new Query())->select('s.id')->from('science.variable_stars s')->where($condition)->column();

        return $ids ? Yii::$app->db->createCommand()->update('science.variable_stars', [
            'ztf_wanted_at' => new Expression('now()'),
            'ztf_attempts' => 0,
            'ztf_retry_after' => null,
        ], ['id' => $ids])->execute() : 0;
    }

    /** @return int the count of the stars waiting for the worker */
    public static function waitingCount(): int
    {
        return (int)VariableStar::find()->where(['not', ['ztf_wanted_at' => null]])->count();
    }

    /**
     * The light curve of a star for the chart (web/js/light-curve-compare.js).
     * @return array status, observations (jd, mag, err, oid), fetched (date), error
     */
    public static function observations(VariableStar $star): array
    {
        $rows = (new Query())->select(['jd', 'magnitude', 'uncertainty', 'ztf_oid'])
            ->from('science.ztf_observations')->where(['variable_star_id' => $star->id])->orderBy('jd')->all();

        if ($star->ztf_wanted_at !== null) {
            $status = self::STATUS_WAITING;
        } elseif ($star->ztf_fetched_at !== null) {
            $status = self::STATUS_OK;
        } elseif ($star->ztf_error !== null) {
            $status = self::STATUS_FAILED;
        } else {
            $status = self::STATUS_NONE;
        }

        return [
            'status' => $status,
            'observations' => array_map(function ($r) {
                return [
                    'jd' => (float)$r['jd'],
                    'mag' => round((float)$r['magnitude'], 4),
                    'err' => $r['uncertainty'] === null ? null : round((float)$r['uncertainty'], 4),
                    'oid' => (string)$r['ztf_oid'],
                ];
            }, $rows),
            'fetched' => $star->ztf_fetched_at ? Yii::$app->formatter->asDate($star->ztf_fetched_at, 'yyyy.MM.dd.') : null,
            'error' => $star->ztf_error,
            'southern' => $star->dec < -31,
        ];
    }
}
