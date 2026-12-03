<?php

namespace app\models\science;

use yii\db\ActiveRecord;

/**
 * A VSX variable star met in a FITS file of Műhely / Változócsillagok (`science.variable_stars`), written by the
 * worker. See README-valtozocsillagok.md.
 *
 * @property int $id
 * @property int $vsx_oid
 * @property string $name
 * @property string|null $var_type VSX type (M, SR, EA, …)
 * @property double $ra
 * @property double $dec
 * @property double|null $max_mag the brightest magnitude in VSX
 * @property string|null $max_band
 * @property double|null $min_mag the faintest, or the amplitude when min_is_amplitude
 * @property string|null $min_band
 * @property bool $min_is_amplitude
 * @property double|null $period days
 * @property double|null $epoch JD
 * @property string $updated_at
 * @property double|null $aavso_from_jd the time span whose AAVSO observations are stored (Aavso)
 * @property double|null $aavso_to_jd
 * @property string|null $aavso_fetched_at
 * @property string|null $ztf_wanted_at the worker is to fetch its ZTF g light curve (components/discoveries/variable/Ztf)
 * @property string|null $ztf_fetched_at
 * @property int|null $ztf_count
 * @property int $ztf_attempts
 * @property string|null $ztf_retry_after
 * @property string|null $ztf_error
 *
 * @property VariableMeasurement[] $measurements
 */
class VariableStar extends ActiveRecord
{
    /** @var int|null the aggregates of the measurements, filled by VariableStarSearch only */
    public $n_measurements;
    /** @var int|null values (not upper limits) */
    public $n_values;
    /** @var int|null */
    public $n_limits;
    /** @var int|null the nights with a value */
    public $n_nights;
    /** @var int|null */
    public $n_uploads;
    /** @var double|null */
    public $first_jd;
    /** @var double|null */
    public $last_jd;
    /** @var double|null the brightest measured value */
    public $measured_min;
    /** @var double|null the faintest measured value */
    public $measured_max;
    /** @var string|null the bands with a value, "TG, V" */
    public $bands;

    public static function tableName()
    {
        return 'science.variable_stars';
    }

    public function getMeasurements()
    {
        return $this->hasMany(VariableMeasurement::class, ['variable_star_id' => 'id']);
    }

    public function getVsxUrl(): string
    {
        return 'https://www.aavso.org/vsx/index.php?view=detail.top&oid=' . $this->vsx_oid;
    }

    /** the range of VSX, e.g. "12,8 – 15,6 V" or "13,4 (±0,06) G" */
    public function getRangeLabel(): string
    {
        if ($this->max_mag === null) {
            return '–';
        }
        $f = \Yii::$app->formatter;
        $text = $f->asDecimal($this->max_mag, 2);
        if ($this->min_mag !== null) {
            $text .= $this->min_is_amplitude
                ? ' (amplitúdó ' . $f->asDecimal($this->min_mag, 2) . ')'
                : ' – ' . $f->asDecimal($this->min_mag, 2);
        }
        return $text . ($this->max_band ? ' ' . $this->max_band : '');
    }

    /** "05h 26m 33.2s" */
    public static function formatRa(float $degrees): string
    {
        $hours = $degrees / 15;
        $h = floor($hours);
        $m = floor(($hours - $h) * 60);
        $s = (($hours - $h) * 60 - $m) * 60;
        return sprintf('%02dh %02dm %04.1fs', $h, $m, $s);
    }

    /** "+34° 12′ 05″" */
    public static function formatDec(float $degrees): string
    {
        $sign = $degrees < 0 ? '−' : '+';
        $a = abs($degrees);
        $d = floor($a);
        $m = floor(($a - $d) * 60);
        $s = (($a - $d) * 60 - $m) * 60;
        return sprintf('%s%02d° %02d′ %02.0f″', $sign, $d, $m, $s);
    }

    /** the page of the star (its light curve) */
    public function getUrl(): array
    {
        return ['/variable-star/star', 'id' => $this->id];
    }
}
