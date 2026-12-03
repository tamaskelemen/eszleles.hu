<?php

namespace app\components\discoveries\variable;

use app\models\science\FitsFile;
use Yii;

/**
 * The transparency of the sky over an upload: the photometric zero point of each measured file against the time
 * (`views/variable-star/_transparency.php` draws it as SVG on the upload page).
 *
 * The worker calibrates every file on its own Gaia comparison stars (V = m + a + k·(BP−RP)), so haze, clouds or a
 * sinking target lower `a` but not the values of the variables. Shown relative to the clearest file of the same
 * camera and band (0 at the top; −0,5 = half a magnitude of light lost), normalised to one second of exposure. A file
 * clearly below its neighbours is marked as a dip (a passing cloud?): its values are calibrated too, but noisier.
 * Only linear ("mért") files have a zero point; the estimated ones are left out.
 */
class TransparencyCurve
{
    const WIDTH = 900;
    const HEIGHT = 260;
    const LEFT = 56;
    const RIGHT = 14;
    const TOP = 14;
    const BOTTOM = 40;

    /** the neighbours on each side a file is compared with */
    const NEIGHBOURS = 3;
    /** this much below the median of its neighbours is a dip, mag */
    const DIP = 0.3;

    /** @var array[] file, jd, zp (normalised), delta, error, series, dip; by time */
    private $points = [];
    /** @var string[] the series: band, camera */
    private $series = [];
    private $xMin;
    private $xMax;
    private $yMin;
    private $yMax;

    /**
     * @param FitsFile[] $files of one upload
     */
    public function __construct(array $files)
    {
        foreach ($files as $file) {
            $fit = $file->photometry['fit'] ?? null;
            if ($file->phot_status !== 'measured' || !isset($fit['a']) || $file->mid_time === null) {
                continue;
            }
            $zp = (float)$fit['a'];
            if ($file->exposure > 0) {
                // V = −2,5·log(flux per second) + zp − 2,5·log(t)
                $zp -= 2.5 * log10($file->exposure);
            }
            $series = implode(' · ', array_filter([$file->phot_band, $file->instrument, $file->binning > 1 ? $file->binning . '×' . $file->binning : null]));
            $this->points[] = [
                'file' => $file,
                'jd' => LightCurve::toJd(strtotime($file->mid_time)),
                'zp' => $zp,
                'error' => isset($fit['zero_point_error']) ? (float)$fit['zero_point_error'] : null,
                'series' => $series,
                'band' => $file->phot_band,
            ];
        }
        usort($this->points, function ($a, $b) { return $a['jd'] <=> $b['jd']; });

        // relative to the clearest file of the series
        $best = [];
        foreach ($this->points as $p) {
            $best[$p['series']] = max($best[$p['series']] ?? -INF, $p['zp']);
        }
        $this->series = array_keys($best);
        foreach ($this->points as &$p) {
            $p['delta'] = $p['zp'] - $best[$p['series']];
        }
        unset($p);
        $this->markDips();
        $this->scale();
    }

    /** there is something to draw: at least two files */
    public function isShown(): bool
    {
        return count($this->points) >= 2;
    }

    /** @return string[] */
    public function getSeries(): array
    {
        return $this->series;
    }

    /**
     * @return array[] x, y, y1, y2 (the error bar or null), dip, color, file (FitsFile), delta, series
     */
    public function getPoints(): array
    {
        $result = [];
        foreach ($this->points as $p) {
            $hasBar = $p['error'] !== null && $p['error'] > 0;
            $result[] = $p + [
                'x' => $this->x($p['jd']),
                'y' => $this->y($p['delta']),
                'y1' => $hasBar ? $this->y(min($this->yMax, $p['delta'] + $p['error'])) : null,
                'y2' => $hasBar ? $this->y(max($this->yMin, $p['delta'] - $p['error'])) : null,
                'color' => LightCurve::BAND_COLORS[$p['band']] ?? LightCurve::BAND_DEFAULT,
            ];
        }
        return $result;
    }

    /** @return array[] the points of each series joined in time order, as px pairs, for the line */
    public function getLines(): array
    {
        $lines = [];
        foreach ($this->getPoints() as $p) {
            $lines[$p['series']][] = [$p['x'], $p['y']];
        }
        return array_filter($lines, function ($line) { return count($line) >= 2; });
    }

    /** the light lost between the clearest and the worst file, mag */
    public function getRange(): float
    {
        return $this->points ? -min(array_column($this->points, 'delta')) : 0.0;
    }

    /** @return array the clearest and the worst point (file, jd, delta) */
    public function getExtremes(): array
    {
        $sorted = $this->points;
        usort($sorted, function ($a, $b) { return $b['delta'] <=> $a['delta']; });
        return [reset($sorted), end($sorted)];
    }

    /** @return array[] the dips (file, jd, delta, below: how far under the neighbours) */
    public function getDips(): array
    {
        return array_values(array_filter($this->points, function ($p) { return $p['dip']; }));
    }

    public function getXTicks(): array
    {
        return LightCurve::timeTicks($this->xMin, $this->xMax, function ($jd) { return $this->x($jd); });
    }

    /** @return array[] px, label */
    public function getYTicks(): array
    {
        $step = LightCurve::niceStep($this->yMax - $this->yMin, 5, [0.02, 0.05, 0.1, 0.2, 0.25, 0.5, 1, 2]);
        $ticks = [];
        $f = Yii::$app->formatter;
        for ($v = floor($this->yMax / $step + 1e-9) * $step; $v >= $this->yMin - 1e-9; $v -= $step) {
            $label = abs($v) < 1e-9 ? '0' : ($v < 0 ? '−' : '+') . $f->asDecimal(abs($v), $step < 0.1 ? 2 : 1);
            $ticks[] = ['px' => $this->y($v), 'label' => $label];
        }
        return $ticks;
    }

    /** px of 0 (the clearest) */
    public function getZeroY(): float
    {
        return $this->y(0);
    }

    public function getArea(): array
    {
        return [self::LEFT, self::TOP, self::WIDTH - self::RIGHT, self::HEIGHT - self::BOTTOM];
    }

    /**
     * A file more than DIP under the median of its neighbours (in time, in its series) is a dip; needs at least
     * two neighbours.
     */
    private function markDips()
    {
        $bySeries = [];
        foreach ($this->points as $i => $p) {
            $bySeries[$p['series']][] = $i;
            $this->points[$i]['dip'] = false;
            $this->points[$i]['below'] = 0.0;
        }
        foreach ($bySeries as $indexes) {
            $n = count($indexes);
            foreach ($indexes as $k => $i) {
                $around = [];
                for ($j = max(0, $k - self::NEIGHBOURS); $j <= min($n - 1, $k + self::NEIGHBOURS); $j++) {
                    if ($j !== $k) {
                        $around[] = $this->points[$indexes[$j]]['delta'];
                    }
                }
                if (count($around) < 2) {
                    continue;
                }
                sort($around);
                $m = count($around);
                $median = $m % 2 ? $around[intdiv($m, 2)] : ($around[$m / 2 - 1] + $around[$m / 2]) / 2;
                $below = $median - $this->points[$i]['delta'];
                if ($below > self::DIP) {
                    $this->points[$i]['dip'] = true;
                    $this->points[$i]['below'] = $below;
                }
            }
        }
    }

    private function scale()
    {
        $jds = array_column($this->points, 'jd') ?: [LightCurve::toJd(time())];
        $pad = max((max($jds) - min($jds)) * 0.04, 1 / 96);
        $this->xMin = min($jds) - $pad;
        $this->xMax = max($jds) + $pad;

        $low = 0.0;
        foreach ($this->points as $p) {
            $low = min($low, $p['delta'] - ($p['error'] ?: 0));
        }
        $span = max(-$low, 0.2);
        $this->yMax = $span * 0.08;
        $this->yMin = -$span * 1.08;
    }

    private function x(float $jd): float
    {
        [$left, , $right] = $this->getArea();
        return round($left + ($jd - $this->xMin) / ($this->xMax - $this->xMin) * ($right - $left), 1);
    }

    /** up is clear: 0 near the top, losses below */
    private function y(float $delta): float
    {
        [, $top, , $bottom] = $this->getArea();
        return round($top + ($this->yMax - $delta) / ($this->yMax - $this->yMin) * ($bottom - $top), 1);
    }
}
