<?php

namespace app\components\discoveries\variable;

use app\models\science\VariableMeasurement;
use app\models\science\VariableStar;
use Yii;

/**
 * The geometry of a light curve chart (`views/variable-star/_light-curve.php` draws it as SVG): the scales, the ticks
 * and the points of the measurements of one star, against the time or, folded by the VSX period, against the phase.
 * Magnitudes grow downwards (bright is up). Upper limits are points too ("fainter than"); measurements without a value
 * (saturated, too uncertain) are left out.
 */
class LightCurve
{
    const WIDTH = 900;
    const HEIGHT = 360;
    const LEFT = 56;
    const RIGHT = 14;
    const TOP = 14;
    const BOTTOM = 40;

    /** JD of 1970-01-01 00:00 UT */
    const UNIX_EPOCH_JD = 2440587.5;

    /** the cycles shown when folded */
    const CYCLES = 2;

    /** the colours of the bands (AAVSO codes); the rest get BAND_DEFAULT */
    const BAND_COLORS = [
        'TG' => '#6fd08c',
        'V' => '#f0c94a',
        'CV' => '#dfe6e6',
        'TB' => '#6aa8ff',
        'B' => '#6aa8ff',
        'TR' => '#ff7a6a',
        'R' => '#ff7a6a',
        'I' => '#c46aff',
    ];
    const BAND_DEFAULT = '#9aa9ac';

    /** limits fainter than this below the faintest value are drawn on the bottom edge */
    const LIMIT_REACH = 1.0;

    /** @var VariableStar */
    public $star;
    /** @var bool against the phase */
    public $folded;
    /** @var double the JD of phase 0 when folded: the VSX epoch, or the first measurement */
    public $epoch;
    /** @var bool the epoch is not from VSX */
    public $epochGuessed = false;

    /** @var VariableMeasurement[] with a jd and a magnitude */
    private $measurements;
    private $xMin;
    private $xMax;
    private $yMin;
    private $yMax;

    /**
     * @param VariableMeasurement[] $measurements
     */
    public function __construct(VariableStar $star, array $measurements, bool $folded = false)
    {
        $this->star = $star;
        $this->folded = $folded && $star->period > 0;
        $this->measurements = array_values(array_filter($measurements, function (VariableMeasurement $m) {
            return $m->jd !== null && $m->magnitude !== null;
        }));

        if ($this->folded) {
            $this->epoch = $star->epoch;
            if ($this->epoch === null) {
                $this->epochGuessed = true;
                $this->epoch = $this->measurements ? min(array_map(function ($m) { return $m->jd; }, $this->measurements)) : 0;
            }
        }
        $this->scale();
    }

    public function isEmpty(): bool
    {
        return !$this->measurements;
    }

    /** a light curve can be folded: there is a period and at least two values */
    public static function canFold(VariableStar $star, array $measurements): bool
    {
        $values = array_filter($measurements, function (VariableMeasurement $m) { return $m->jd !== null && $m->hasValue(); });
        return $star->period > 0 && count($values) >= 2;
    }

    /** the phase of a JD, 0 ≤ phase < 1 */
    public function phase(float $jd): float
    {
        $phase = fmod(($jd - $this->epoch) / $this->star->period, 1.0);
        return $phase < 0 ? $phase + 1 : $phase;
    }

    /**
     * The points to draw: one per measurement, CYCLES per measurement when folded.
     * @return array[] x, y (px), y1, y2 (the error bar, px, or null), limit (bool), clamped (the limit is beyond the
     * bottom edge), band, color, method, doubtful, measurement
     */
    public function getPoints(): array
    {
        $points = [];
        foreach ($this->measurements as $m) {
            $xs = $this->folded
                ? array_map(function ($cycle) use ($m) { return $this->phase($m->jd) + $cycle; }, range(0, self::CYCLES - 1))
                : [$m->jd];
            $mag = (float)$m->magnitude;
            $clamped = $m->upper_limit && $mag > $this->yMax;
            $y = $this->y($clamped ? $this->yMax : $mag);
            $hasBar = !$m->upper_limit && $m->error !== null && $m->error > 0;
            foreach ($xs as $x) {
                $points[] = [
                    'x' => $this->x($x),
                    'y' => $y,
                    'y1' => $hasBar ? $this->y(max($this->yMin, $mag - $m->error)) : null,
                    'y2' => $hasBar ? $this->y(min($this->yMax, $mag + $m->error)) : null,
                    'limit' => (bool)$m->upper_limit,
                    'clamped' => $clamped,
                    'band' => $m->band,
                    'color' => self::BAND_COLORS[$m->band] ?? self::BAND_DEFAULT,
                    'method' => $m->method,
                    'doubtful' => $m->isDoubtful(),
                    'measurement' => $m,
                ];
            }
        }
        // limits and doubtful values below the good ones
        usort($points, function ($a, $b) {
            return [!$a['limit'], !$a['doubtful']] <=> [!$b['limit'], !$b['doubtful']];
        });
        return $points;
    }

    /** @return array[] px, label */
    public function getXTicks(): array
    {
        if ($this->folded) {
            $ticks = [];
            for ($phase = 0; $phase <= self::CYCLES + 1e-9; $phase += 0.25) {
                $ticks[] = ['px' => $this->x($phase), 'label' => Yii::$app->formatter->asDecimal($phase, 2)];
            }
            return $ticks;
        }

        return self::timeTicks($this->xMin, $this->xMax, function ($jd) { return $this->x($jd); });
    }

    /** @return array[] px, label */
    public function getYTicks(): array
    {
        $step = self::niceStep($this->yMax - $this->yMin, 6, [0.01, 0.02, 0.05, 0.1, 0.2, 0.25, 0.5, 1, 2, 5]);
        $ticks = [];
        for ($mag = ceil($this->yMin / $step - 1e-9) * $step; $mag <= $this->yMax + 1e-9; $mag += $step) {
            $ticks[] = ['px' => $this->y($mag), 'label' => Yii::$app->formatter->asDecimal($mag, $step < 0.1 ? 2 : 1)];
        }
        return $ticks;
    }

    /**
     * The VSX range as px (top = brightest), clipped to the chart, or null when unknown or outside.
     * @return array|null top, bottom, label
     */
    public function getVsxRange(): ?array
    {
        $s = $this->star;
        if ($s->max_mag === null || $s->min_mag === null) {
            return null;
        }
        $faint = $s->min_is_amplitude ? $s->max_mag + $s->min_mag : $s->min_mag;
        if ($faint < $this->yMin || $s->max_mag > $this->yMax) {
            return null;
        }
        return [
            'top' => $this->y(max($this->yMin, $s->max_mag)),
            'bottom' => $this->y(min($this->yMax, $faint)),
            'label' => 'VSX: ' . $s->getRangeLabel(),
        ];
    }

    /** the chart area: left, top, right, bottom (px) */
    public function getArea(): array
    {
        return [self::LEFT, self::TOP, self::WIDTH - self::RIGHT, self::HEIGHT - self::BOTTOM];
    }

    public function getXLabel(): string
    {
        return $this->folded ? 'Fázis (periódus: ' . self::formatPeriod($this->star->period) . ')' : 'Idő (UT)';
    }

    /** "0,0368554 nap (53,1 perc)" */
    public static function formatPeriod(float $days): string
    {
        $f = Yii::$app->formatter;
        $text = $f->asDecimal($days, $days < 1 ? 7 : ($days < 100 ? 4 : 1)) . ' nap';
        if ($days < 1 / 24 * 2) {
            $text .= ' (' . $f->asDecimal($days * 1440, 1) . ' perc)';
        } elseif ($days < 2) {
            $text .= ' (' . $f->asDecimal($days * 24, 2) . ' óra)';
        }
        return $text;
    }

    public static function toUnix(float $jd): float
    {
        return ($jd - self::UNIX_EPOCH_JD) * 86400;
    }

    public static function toJd(float $unix): float
    {
        return $unix / 86400 + self::UNIX_EPOCH_JD;
    }

    private function scale()
    {
        if ($this->folded) {
            // a margin, so the points at phase 0 are not on the frame
            $this->xMin = -0.03;
            $this->xMax = self::CYCLES + 0.03;
        } else {
            $jds = array_map(function ($m) { return (float)$m->jd; }, $this->measurements) ?: [self::toJd(time())];
            $this->xMin = min($jds);
            $this->xMax = max($jds);
            // a margin on both sides; a single night gets at least an hour
            $pad = max(($this->xMax - $this->xMin) * 0.04, 1 / 48);
            $this->xMin -= $pad;
            $this->xMax += $pad;
        }

        $low = [];
        $high = [];
        foreach ($this->measurements as $m) {
            if (!$m->upper_limit) {
                $low[] = $m->magnitude - ($m->error ?: 0);
                $high[] = $m->magnitude + ($m->error ?: 0);
            }
        }
        if (!$low) {
            // only upper limits
            foreach ($this->measurements as $m) {
                $low[] = $m->magnitude - 0.5;
                $high[] = $m->magnitude;
            }
        }
        $low = $low ? min($low) : 10;
        $high = $high ? max($high) : 12;
        // the limits near the values are shown at their place, the rest on the bottom edge
        foreach ($this->measurements as $m) {
            if ($m->upper_limit && $m->magnitude <= $high + self::LIMIT_REACH) {
                $high = max($high, (float)$m->magnitude);
            }
        }
        $span = max($high - $low, 0.3);
        $middle = ($low + $high) / 2;
        $this->yMin = $middle - $span / 2 - $span * 0.08;
        $this->yMax = $middle + $span / 2 + $span * 0.12;
    }

    private function x(float $value): float
    {
        [$left, , $right] = $this->getArea();
        return round($left + ($value - $this->xMin) / ($this->xMax - $this->xMin) * ($right - $left), 1);
    }

    private function y(float $mag): float
    {
        [, $top, , $bottom] = $this->getArea();
        return round($top + ($mag - $this->yMin) / ($this->yMax - $this->yMin) * ($bottom - $top), 1);
    }

    /**
     * The ticks of a time axis between two JDs, about 7, labelled in UT (the date only where it changes).
     * @param callable $x JD → px
     * @return array[] px, label
     */
    public static function timeTicks(float $jdFrom, float $jdTo, callable $x): array
    {
        $from = self::toUnix($jdFrom);
        $to = self::toUnix($jdTo);
        $step = self::niceTimeStep($to - $from);
        $formatter = clone Yii::$app->formatter;
        $formatter->timeZone = 'UTC';
        $ticks = [];
        $lastDay = null;
        for ($t = ceil($from / $step) * $step; $t <= $to; $t += $step) {
            $day = gmdate('Y-m-d', (int)$t);
            if ($step < 86400) {
                $format = $day === $lastDay ? 'php:H:i' : 'php:m.d. H:i';
            } else {
                $format = $step >= 180 * 86400 ? 'php:Y.m.' : 'php:Y.m.d.';
            }
            $ticks[] = ['px' => $x(self::toJd($t)), 'label' => $formatter->asDatetime((int)$t, $format)];
            $lastDay = $day;
        }
        return $ticks;
    }

    /** the step of the time ticks, seconds, for about 7 ticks */
    private static function niceTimeStep(float $seconds): float
    {
        $minute = 60;
        $hour = 3600;
        $day = 86400;
        return self::niceStep($seconds, 7, [
            5 * $minute, 10 * $minute, 15 * $minute, 30 * $minute, $hour, 2 * $hour, 3 * $hour, 6 * $hour, 12 * $hour,
            $day, 2 * $day, 5 * $day, 7 * $day, 14 * $day, 30 * $day, 61 * $day, 91 * $day, 182 * $day, 365 * $day,
            2 * 365 * $day, 5 * 365 * $day,
        ]);
    }

    /** the first step of the list that gives at most $count ticks over the span */
    public static function niceStep(float $span, int $count, array $steps): float
    {
        foreach ($steps as $step) {
            if ($span / $step <= $count) {
                return $step;
            }
        }
        return end($steps);
    }
}
