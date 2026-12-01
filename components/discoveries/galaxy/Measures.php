<?php

namespace app\components\discoveries\galaxy;

use app\models\science\Analysis;

/**
 * The measures of the galaxy morphology, by key of `science.measurements` (the worker writes the keys, the meaning is
 * here). A key the worker writes but is not here is shown with its key as label. The order is the order of the page.
 */
class Measures
{
    /** @return string[] the categories with their titles, in order */
    public static function getCategories(): array
    {
        return [
            Measure::CATEGORY_MORPHOLOGY => 'Belső morfológia',
            Measure::CATEGORY_PHOTOMETRY => 'Fotometriai jellemzők',
            Measure::CATEGORY_QUALITY => 'Megfigyelési minőség és konzisztencia',
        ];
    }

    /** @return string[] the reliability levels */
    public static function getLevels(): array
    {
        return [
            Measure::LEVEL_RELIABLE => 'Megbízható: geometria, a különböző távcsövek képei összevethetők',
            Measure::LEVEL_RELATIVE => 'Relatív: a kép mélységétől és feldolgozásától függ',
            Measure::LEVEL_CALIBRATED => 'Kalibrált adat kell hozzá',
        ];
    }

    /** @var Measure[]|null */
    private static $all;

    /** @return Measure[] by key */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $m = Measure::CATEGORY_MORPHOLOGY;
        $q = Measure::CATEGORY_QUALITY;
        $reliable = Measure::LEVEL_RELIABLE;
        $relative = Measure::LEVEL_RELATIVE;
        $ref = 'A referencia-izofótán mérve: azon a kontúron, amelynek a területe a katalógus ellipsziséé (kb. D25), '
            . 'így minden képen a galaxis ugyanazon részét mérjük.';

        $list = [
            // the center is shown from center_ra and center_dec together
            new Measure('center_offset', 'Középpont eltérése a katalógustól', '″', $m, $reliable, 1,
                'A mag (a legfényesebb folt a katalógus szerinti hely közelében) fénnyel súlyozott középpontjának távolsága a katalógus pozíciójától.'),
            new Measure('major_axis', 'Nagytengely', '′', $m, $reliable, 2,
                'Az izofóta területével és második momentumaival azonos ellipszis nagytengelye. ' . $ref),
            new Measure('minor_axis', 'Kistengely', '′', $m, $reliable, 2, 'Ugyanazon ellipszis kistengelye. ' . $ref),
            new Measure('axis_ratio', 'Tengelyarány (b/a)', '', $m, $reliable, 2, 'Kistengely / nagytengely. ' . $ref),
            new Measure('ellipticity', 'Lapultság (1 − b/a)', '', $m, $reliable, 2, '0: kerek, 1: vonal. ' . $ref),
            new Measure('position_angle', 'Pozíciószög', '°', $m, $reliable, 1,
                'A nagytengely iránya északtól kelet felé, 0–180°, a plate solving WCS-éből. ' . $ref, 1, true),
            new Measure('optical_extent', 'Látható kiterjedés', '′', $m, $relative, 2,
                'A 2σ-s izofóta leghosszabb átmérője: azt mutatja, meddig ér a galaxis fénye ezen a képen (a kép mélységétől függ).'),
            new Measure('isophotal_area', 'Izofóta-terület', '′²', $m, $relative, 2,
                'A háttérzaj kétszeresénél fényesebb, összefüggő terület (a kép mélységétől függ).'),

            new Measure('fwhm', 'Csillagok FWHM-je', '″', $q, null, 2,
                'A galaxis körüli, nem beégett csillagokra illesztett 2D Gauss-profilok félértékszélességének mediánja. A seeing, a fókusz, a vezetés, az optika és a feldolgozás együtt adja, nem csak a távcső felbontása.'),
            new Measure('psf_ellipticity', 'Csillagok lapultsága', '', $q, null, 2,
                'Az illesztett csillagprofilok lapultságának mediánja: a vezetés és az optika minősége (0: kerek csillagok).'),
            new Measure('resolution', 'Felbontás', ' FWHM', $q, null, 0,
                'Hány csillagkorong-átmérő fér a nagytengelyre: minél több, annál finomabb részletek mérhetők.'),
            new Measure('depth', 'Mélység', '×', $q, null, 2,
                'A 2σ-s izofóta területe a katalógus ellipszisének területéhez képest: 1 felett a kép a katalógus méreténél is tovább ér.'),
            new Measure('galaxy_snr', 'Jel/zaj (galaxis)', '', $q, null, 0,
                'A galaxis fénye a referencia-izofótán belül, osztva a háttérzaj és a pixelszám gyökének szorzatával.'),
            new Measure('dynamic_range', 'Dinamikatartomány', '', $q, null, 0,
                'A galaxis legfényesebb (simított) pontja a háttérzaj egységében.'),
            new Measure('background_noise', 'Háttérzaj', '%', $q, null, 2,
                'A háttér szórása a teljes skála százalékában (egy eredeti pixelre).', 100),
            new Measure('background_gradient', 'Háttérgradiens', '%', $q, null, 2,
                'Mennyit változik a háttér a képen (a teljes skála százalékában), egy illesztett síkból: egyenetlen megvilágítás, fényszennyezés.'),
            new Measure('saturation', 'Beégett rész', '%', $q, null, 1,
                'A galaxis pixeleinek hány százaléka van a skála tetején (beégett mag).', 100),
            new Measure('coverage', 'Lefedettség', '%', $q, null, 0,
                'A katalógus ellipszisének hány százaléka van a képen.', 100),
            new Measure('star_count', 'Mért csillagok', '', $q, null, 0, 'Hány csillagra sikerült profilt illeszteni (legfeljebb 60).'),
            new Measure('star_density', 'Csillagsűrűség', '/′²', $q, null, 2,
                'Az 5σ felett észlelt pontforrások száma négyzetívpercenként a galaxis környékén: a kép mélységét is mutatja.'),
            new Measure('reference_level', 'Referencia-izofóta', 'σ', $q, null, 1,
                'Hány háttérzajnyi fényességnél van a referencia-izofóta. 2σ: a kép nem éri el a katalógus méretét.'),
            new Measure('pixel_scale', 'Lépték', '″/px', $q, null, 2, 'A plate solvingból.'),
        ];

        self::$all = [];
        foreach ($list as $measure) {
            self::$all[$measure->key] = $measure;
        }

        return self::$all;
    }

    public static function get(string $key): Measure
    {
        return self::all()[$key] ?? new Measure($key, $key, '', Measure::CATEGORY_QUALITY, null, 3, '');
    }

    /** @return Measure[] of a category, in order */
    public static function ofCategory(string $category): array
    {
        return array_filter(self::all(), function (Measure $m) use ($category) {
            return $m->category === $category;
        });
    }

    /** the measures in the comparison table across the images */
    const COMPARED = ['major_axis', 'minor_axis', 'axis_ratio', 'position_angle', 'center_offset', 'optical_extent',
        'fwhm', 'resolution', 'depth', 'galaxy_snr'];

    /** the flags that make the shape of an image unreliable: left out of the consensus (a blended galaxy is blended
     * on every image, the same way) */
    const UNRELIABLE_FLAGS = ['edge'];

    /**
     * The consensus of the images: a weighted mean (1/σ², the spread of the images added to the errors, so one image
     * with a tiny error does not decide alone), the median and the robust scatter (1.4826 × MAD). Angles are averaged
     * as axes (doubled). Images with an unreliable shape are left out of the shape measures.
     *
     * @param Analysis[] $analyses measured ones
     * @return array[] by key: n, mean, error, median, scatter
     */
    public static function consensus(array $analyses): array
    {
        $result = [];

        foreach (self::all() as $key => $measure) {
            $values = [];
            $errors = [];

            foreach ($analyses as $analysis) {
                $value = $analysis->value($key);
                if ($value === null) {
                    continue;
                }
                if ($measure->category === Measure::CATEGORY_MORPHOLOGY
                    && array_intersect(self::UNRELIABLE_FLAGS, $analysis->flags ?: [])) {
                    continue;
                }
                $values[] = $value;
                $errors[] = $analysis->error($key);
            }

            if (!$values) {
                continue;
            }

            $result[$key] = $measure->axial ? self::axialStats($values) : self::stats($values, $errors);
        }

        return $result;
    }

    private static function stats(array $values, array $errors): array
    {
        $median = self::median($values);
        $scatter = 1.4826 * self::median(array_map(function ($v) use ($median) {
            return abs($v - $median);
        }, $values));

        $sumW = 0;
        $sum = 0;
        foreach ($values as $i => $v) {
            $variance = ($errors[$i] ?? 0) ** 2 + $scatter ** 2;
            $w = $variance > 0 ? 1 / $variance : 1;
            $sumW += $w;
            $sum += $w * $v;
        }

        return [
            'n' => count($values),
            'mean' => $sum / $sumW,
            'error' => count($values) > 1 ? sqrt(1 / $sumW) : null,
            'median' => $median,
            'scatter' => count($values) > 1 ? $scatter : null,
        ];
    }

    /** angles of axes (0–180°): the mean of the doubled angles */
    private static function axialStats(array $values): array
    {
        $x = 0;
        $y = 0;
        foreach ($values as $v) {
            $x += cos(deg2rad(2 * $v));
            $y += sin(deg2rad(2 * $v));
        }
        $n = count($values);
        $mean = fmod(rad2deg(atan2($y, $x)) / 2 + 180, 180);
        // the mean resultant length: 1 if they agree, 0 if they point anywhere
        $r = sqrt($x * $x + $y * $y) / $n;
        $scatter = $n > 1 ? rad2deg(sqrt(-2 * log(max($r, 1e-9)))) / 2 : null;

        return [
            'n' => $n,
            'mean' => $mean,
            'error' => $scatter !== null ? $scatter / sqrt($n) : null,
            'median' => $mean,
            'scatter' => $scatter,
        ];
    }

    private static function median(array $values): float
    {
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return $n % 2 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }
}
