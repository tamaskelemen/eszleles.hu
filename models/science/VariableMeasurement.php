<?php

namespace app\models\science;

use yii\db\ActiveRecord;

/**
 * The brightness of a variable star on one FITS file (`science.variable_measurements`), measured by the worker. See
 * README-valtozocsillagok.md.
 *
 * @property int $id
 * @property int $fits_file_id
 * @property int $variable_star_id
 * @property double|null $jd the middle of the exposure
 * @property double|null $magnitude null when it could not be measured (saturated, too uncertain)
 * @property double|null $error
 * @property string $band AAVSO code: TG, V, CV
 * @property bool $upper_limit not seen: fainter than magnitude
 * @property string $method measured (linear) / estimated (rank-based)
 * @property double|null $snr
 * @property double $x pixel position on the processed image (FITS order: row 0 is the bottom)
 * @property double $y
 * @property int|null $comparison_count
 * @property string[] $flags see getFlagLabels()
 * @property int|null $pipeline_version
 * @property string $created_at
 *
 * @property VariableStar $star
 * @property FitsFile $file
 */
class VariableMeasurement extends ActiveRecord
{
    const METHOD_MEASURED = 'measured';
    const METHOD_ESTIMATED = 'estimated';

    public static function tableName()
    {
        return 'science.variable_measurements';
    }

    public function getStar()
    {
        return $this->hasOne(VariableStar::class, ['id' => 'variable_star_id']);
    }

    public function getFile()
    {
        return $this->hasOne(FitsFile::class, ['id' => 'fits_file_id']);
    }

    /** what the flags of the worker (photometry.py) mean */
    public static function getFlagLabels(): array
    {
        return [
            'blend' => 'közeli csillag zavarhatja',
            'background' => 'egyenetlen háttér (köd?)',
            'saturated' => 'beégett',
            'no_color' => 'nincs Gaia színe',
            'offset' => 'a középpont eltér a katalógustól',
            'linearity_uncertain' => 'a linearitás bizonytalan',
            'time_estimated' => 'becsült időpont (stack)',
            'outside_comparisons' => 'az összehasonlítók tartományán kívül',
            'too_uncertain' => 'túl bizonytalan',
            'narrowband_filter' => 'keskenysávú / LP szűrő',
        ];
    }

    /** the flags that make the value doubtful (time_estimated only makes the time so) */
    const DOUBTFUL = ['blend', 'background', 'offset', 'linearity_uncertain', 'outside_comparisons', 'narrowband_filter'];

    public function hasValue(): bool
    {
        return $this->magnitude !== null && !$this->upper_limit;
    }

    public function isDoubtful(): bool
    {
        return (bool)array_intersect($this->flags ?: [], self::DOUBTFUL);
    }

    /** "12,43 ± 0,07", "> 16,20" or "–" */
    public function getValueLabel(): string
    {
        $f = \Yii::$app->formatter;
        if ($this->magnitude === null) {
            return '–';
        }
        if ($this->upper_limit) {
            return '> ' . $f->asDecimal($this->magnitude, 2);
        }
        return $f->asDecimal($this->magnitude, 2) . ($this->error !== null ? ' ± ' . $f->asDecimal($this->error, 2) : '');
    }
}
