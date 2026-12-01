<?php

namespace app\models\science;

use app\models\Image;
use app\models\SkyObject;
use yii\db\ActiveRecord;

/**
 * The latest result of a measuring step of the pipeline for one object of one image (`science.analyses`), written by
 * the Python worker, see README-felfedezesek.md. The numbers are in `science.measurements`.
 *
 * @property int $id
 * @property string $module e.g. galaxy_morphology
 * @property int $image_id
 * @property int $sky_object_id
 * @property int|null $job_id
 * @property string $status measured / failed
 * @property string|null $message why it failed
 * @property string[] $flags see getFlagLabels()
 * @property double|null $quality_score 0–100, to pick the best image
 * @property int[]|null $region the cut-out, x0, y0, x1, y1 in image pixels
 * @property array|null $overlays the layers of the image viewer, SVG coordinates of the original image
 * @property int $pipeline_version
 * @property int|null $duration_ms
 * @property string $analysed_at
 *
 * @property Image $image
 * @property SkyObject $skyObject
 * @property Job|null $job
 * @property Measurement[] $measurements indexed by key
 */
class Analysis extends ActiveRecord
{
    const MODULE_GALAXY_MORPHOLOGY = 'galaxy_morphology';

    const STATUS_MEASURED = 'measured';
    const STATUS_FAILED = 'failed';

    public static function tableName()
    {
        return 'science.analyses';
    }

    /** what the flags of the worker mean, and whether they make the shape less reliable */
    public static function getFlagLabels(): array
    {
        return [
            'shallow' => 'Sekély: a kép nem éri el a katalógus méretét, a forma a leghalványabb izofótán mérve',
            'blended' => 'Összeolvad egy másik galaxissal, le kellett választani',
            'edge' => 'A kép széle levágja',
            'round' => 'Majdnem kerek, a pozíciószög bizonytalan',
            'saturated_core' => 'Beégett mag',
            'clipped_background' => 'Feketére vágott háttér',
            'few_stars' => 'Kevés mérhető csillag (nincs FWHM)',
        ];
    }

    public function getFlagLabel(string $flag): string
    {
        return self::getFlagLabels()[$flag] ?? $flag;
    }

    public function getImage()
    {
        return $this->hasOne(Image::class, ['id' => 'image_id']);
    }

    public function getSkyObject()
    {
        return $this->hasOne(SkyObject::class, ['id' => 'sky_object_id']);
    }

    public function getJob()
    {
        return $this->hasOne(Job::class, ['id' => 'job_id']);
    }

    public function getMeasurements()
    {
        return $this->hasMany(Measurement::class, ['analysis_id' => 'id'])->indexBy('key');
    }

    public function isMeasured(): bool
    {
        return $this->status === self::STATUS_MEASURED;
    }

    public function hasFlag(string $flag): bool
    {
        return in_array($flag, $this->flags ?: [], true);
    }

    /** @return float|null */
    public function value(string $key)
    {
        $m = $this->measurements[$key] ?? null;

        return $m ? $m->value : null;
    }

    /** @return float|null */
    public function error(string $key)
    {
        $m = $this->measurements[$key] ?? null;

        return $m ? $m->error : null;
    }
}
