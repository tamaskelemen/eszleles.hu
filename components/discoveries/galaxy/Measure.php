<?php

namespace app\components\discoveries\galaxy;

/**
 * What a measured number (a key of `science.measurements`) is: label, unit, category, reliability, how it is shown.
 */
class Measure
{
    /** the shape of the galaxy: can be compared across the images */
    const CATEGORY_MORPHOLOGY = 'morphology';
    /** the light of the galaxy */
    const CATEGORY_PHOTOMETRY = 'photometry';
    /** the image: how good it is for measuring */
    const CATEGORY_QUALITY = 'quality';

    /** geometry, can be compared across telescopes */
    const LEVEL_RELIABLE = 1;
    /** depends on the processing and the depth of the image: comparable within an image, relative across them */
    const LEVEL_RELATIVE = 2;
    /** needs calibrated, linear data */
    const LEVEL_CALIBRATED = 3;

    /** @var string */
    public $key;
    /** @var string */
    public $label;
    /** @var string e.g. "′", appended after the number */
    public $unit;
    /** @var string */
    public $category;
    /** @var int|null one of LEVEL_*, null for the quality of the image */
    public $level;
    /** @var int */
    public $decimals;
    /** @var float the stored value is multiplied by it for showing (e.g. 100 for %) */
    public $factor;
    /** @var string what it is and how it is measured */
    public $help;
    /** @var bool an angle of 0–180°: averaged as an axis */
    public $axial;

    public function __construct(string $key, string $label, string $unit, string $category, ?int $level, int $decimals,
                                string $help, float $factor = 1, bool $axial = false)
    {
        $this->key = $key;
        $this->label = $label;
        $this->unit = $unit;
        $this->category = $category;
        $this->level = $level;
        $this->decimals = $decimals;
        $this->help = $help;
        $this->factor = $factor;
        $this->axial = $axial;
    }

    /** e.g. "12,3′" or "–" */
    public function format(?float $value, bool $unit = true): string
    {
        if ($value === null) {
            return '–';
        }

        $text = number_format($value * $this->factor, $this->decimals, ',', ' ');

        return $unit && $this->unit !== '' ? $text . ($this->unit === '%' || mb_strlen($this->unit) > 1 ? ' ' : '') . $this->unit : $text;
    }

    /** e.g. "± 0,4" or "" */
    public function formatError(?float $error): string
    {
        if ($error === null) {
            return '';
        }

        return '± ' . number_format($error * $this->factor, $this->decimals, ',', ' ');
    }
}
