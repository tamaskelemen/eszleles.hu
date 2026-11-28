<?php
namespace app\components;

/**
 * Times of the main phases of the Moon (new moon, first quarter, full moon, last quarter), good to about a minute.
 * Jean Meeus: Astronomical Algorithms, 2nd edition, chapter 49. (Astro::moonPhase() is far too rough for this.)
 */
class MoonPhases
{
    const NEW_MOON = 'new';
    const FIRST_QUARTER = 'first_quarter';
    const FULL_MOON = 'full';
    const LAST_QUARTER = 'last_quarter';

    /** The fraction of the lunation of the phases */
    const FRACTIONS = [
        self::NEW_MOON => 0,
        self::FIRST_QUARTER => 0.25,
        self::FULL_MOON => 0.5,
        self::LAST_QUARTER => 0.75,
    ];

    /** Seconds between Terrestrial Time and UT (ΔT), about right for the 2020s-2030s */
    const DELTA_T = 69;

    /**
     * @return string[] Hungarian names indexed by phase
     */
    public static function getNames()
    {
        return [
            self::NEW_MOON => 'Újhold',
            self::FIRST_QUARTER => 'Első negyed',
            self::FULL_MOON => 'Telihold',
            self::LAST_QUARTER => 'Utolsó negyed',
        ];
    }

    /**
     * @param int $from unix timestamp
     * @param int $to unix timestamp
     * @return array[] ['phase' => one of the constants, 'time' => unix timestamp] in order of time, from <= time < to
     */
    public static function between($from, $to)
    {
        $phases = [];
        // the lunation number of the new moon around $from (0 = 2000-01-06)
        $k = floor(($from / 86400 + 2440587.5 - 2451550.09766) / 29.530588861) - 1;

        for (; ; $k++) {
            foreach (self::FRACTIONS as $phase => $fraction) {
                $time = self::time($k + $fraction);
                if ($time >= $to) {
                    return $phases;
                }
                if ($time >= $from) {
                    $phases[] = ['phase' => $phase, 'time' => $time];
                }
            }
        }
    }

    /**
     * @param float $k lunation number plus the fraction of the phase (.0, .25, .5, .75)
     * @return int unix timestamp (UT)
     */
    public static function time($k)
    {
        $t = $k / 1236.85;
        $jde = 2451550.09766 + 29.530588861 * $k + 0.00015437 * $t ** 2 - 0.000000150 * $t ** 3 + 0.00000000073 * $t ** 4;

        $e = 1 - 0.002516 * $t - 0.0000074 * $t ** 2;
        $m = deg2rad(2.5534 + 29.10535670 * $k - 0.0000014 * $t ** 2 - 0.00000011 * $t ** 3);
        $mm = deg2rad(201.5643 + 385.81693528 * $k + 0.0107582 * $t ** 2 + 0.00001238 * $t ** 3 - 0.000000058 * $t ** 4);
        $f = deg2rad(160.7108 + 390.67050284 * $k - 0.0016118 * $t ** 2 - 0.00000227 * $t ** 3 + 0.000000011 * $t ** 4);
        $omega = deg2rad(124.7746 - 1.56375588 * $k + 0.0020672 * $t ** 2 + 0.00000215 * $t ** 3);

        $fraction = round($k - floor($k), 2);

        if ($fraction == 0 || $fraction == 0.5) {
            $isNew = $fraction == 0;
            $correction =
                ($isNew ? -0.40720 : -0.40614) * sin($mm)
                + ($isNew ? 0.17241 : 0.17302) * $e * sin($m)
                + ($isNew ? 0.01608 : 0.01614) * sin(2 * $mm)
                + ($isNew ? 0.01039 : 0.01043) * sin(2 * $f)
                + ($isNew ? 0.00739 : 0.00734) * $e * sin($mm - $m)
                + ($isNew ? -0.00514 : -0.00515) * $e * sin($mm + $m)
                + ($isNew ? 0.00208 : 0.00209) * $e * $e * sin(2 * $m)
                - 0.00111 * sin($mm - 2 * $f)
                - 0.00057 * sin($mm + 2 * $f)
                + 0.00056 * $e * sin(2 * $mm + $m)
                - 0.00042 * sin(3 * $mm)
                + 0.00042 * $e * sin($m + 2 * $f)
                + 0.00038 * $e * sin($m - 2 * $f)
                - 0.00024 * $e * sin(2 * $mm - $m)
                - 0.00017 * sin($omega)
                - 0.00007 * sin($mm + 2 * $m)
                + 0.00004 * sin(2 * $mm - 2 * $f)
                + 0.00004 * sin(3 * $m)
                + 0.00003 * sin($mm + $m - 2 * $f)
                + 0.00003 * sin(2 * $mm + 2 * $f)
                - 0.00003 * sin($mm + $m + 2 * $f)
                + 0.00003 * sin($mm - $m + 2 * $f)
                - 0.00002 * sin($mm - $m - 2 * $f)
                - 0.00002 * sin(3 * $mm + $m)
                + 0.00002 * sin(4 * $mm);
        } else {
            $correction =
                -0.62801 * sin($mm)
                + 0.17172 * $e * sin($m)
                - 0.01183 * $e * sin($mm + $m)
                + 0.00862 * sin(2 * $mm)
                + 0.00804 * sin(2 * $f)
                + 0.00454 * $e * sin($mm - $m)
                + 0.00204 * $e * $e * sin(2 * $m)
                - 0.00180 * sin($mm - 2 * $f)
                - 0.00070 * sin($mm + 2 * $f)
                - 0.00040 * sin(3 * $mm)
                - 0.00034 * $e * sin(2 * $mm - $m)
                + 0.00032 * $e * sin($m + 2 * $f)
                + 0.00032 * $e * sin($m - 2 * $f)
                - 0.00028 * $e * $e * sin($mm + 2 * $m)
                + 0.00027 * $e * sin(2 * $mm + $m)
                - 0.00017 * sin($omega)
                - 0.00005 * sin($mm - $m - 2 * $f)
                + 0.00004 * sin(2 * $mm + 2 * $f)
                - 0.00004 * sin($mm + $m + 2 * $f)
                + 0.00004 * sin($mm - 2 * $m)
                + 0.00003 * sin($mm + $m - 2 * $f)
                + 0.00003 * sin(3 * $m)
                + 0.00002 * sin(2 * $mm - 2 * $f)
                + 0.00002 * sin($mm - $m + 2 * $f)
                - 0.00002 * sin(3 * $mm + $m);

            $w = 0.00306 - 0.00038 * $e * cos($m) + 0.00026 * cos($mm) - 0.00002 * cos($mm - $m)
                + 0.00002 * cos($mm + $m) + 0.00002 * cos(2 * $f);
            $correction += $fraction == 0.25 ? $w : -$w;
        }

        // corrections for all the phases
        $planetary = [
            [0.000325, 299.77, 0.107408, -0.009173],
            [0.000165, 251.88, 0.016321, 0],
            [0.000164, 251.83, 26.651886, 0],
            [0.000126, 349.42, 36.412478, 0],
            [0.000110, 84.66, 18.206239, 0],
            [0.000062, 141.74, 53.303771, 0],
            [0.000060, 207.14, 2.453732, 0],
            [0.000056, 154.84, 7.306860, 0],
            [0.000047, 34.52, 27.261239, 0],
            [0.000042, 207.19, 0.121824, 0],
            [0.000040, 291.34, 1.844379, 0],
            [0.000037, 161.72, 24.198154, 0],
            [0.000035, 239.56, 25.513099, 0],
            [0.000023, 331.55, 3.592518, 0],
        ];
        foreach ($planetary as list($coefficient, $base, $perK, $perT2)) {
            $correction += $coefficient * sin(deg2rad($base + $perK * $k + $perT2 * $t ** 2));
        }

        $jde += $correction;

        return (int)round(($jde - 2440587.5) * 86400 - self::DELTA_T);
    }
}
