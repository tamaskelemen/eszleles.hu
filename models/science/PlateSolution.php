<?php

namespace app\models\science;

use app\models\Image;
use app\models\SkyObject;
use yii\db\ActiveRecord;

/**
 * The latest plate solving result of an original image (`science.plate_solutions`), written by the Python worker,
 * see README-tudomany.md. Angles are in degrees (J2000), sizes of the field in degrees too.
 *
 * @property int $image_id
 * @property int|null $job_id the job that made it
 * @property string $status solved / failed
 * @property double|null $ra of the center of the image
 * @property double|null $dec
 * @property double|null $field_width along the width of the image
 * @property double|null $field_height
 * @property double|null $radius from the center to a corner
 * @property double|null $pixel_scale arcsec/pixel of the original image
 * @property double|null $orientation the direction of the top of the image, east of north
 * @property bool|null $mirrored whether the image is a mirror image of the sky
 * @property array|null $corners RA/Dec of the corners: [[ra, dec], …] top left, top right, bottom right, bottom left
 * @property string|null $wcs the FITS WCS header (pixel y counted from the bottom row, as in FITS)
 * @property string|null $index_name the astrometry.net index file that solved it
 * @property int|null $image_width
 * @property int|null $image_height
 * @property int|null $hint_sky_object_id the identified object whose position helped the search
 * @property bool $hint_used whether the search started around the object
 * @property bool|null $hint_in_field whether the object is in the image
 * @property double|null $hint_offset the distance of the object from the center, in arc minutes
 * @property int $pipeline_version
 * @property string|null $solver_version
 * @property int|null $duration_ms
 * @property string $solved_at
 *
 * @property Image $image
 * @property SkyObject|null $hintSkyObject
 * @property Job|null $job
 */
class PlateSolution extends ActiveRecord
{
    const STATUS_SOLVED = 'solved';
    const STATUS_FAILED = 'failed';

    public static function tableName()
    {
        return 'science.plate_solutions';
    }

    public function getImage()
    {
        return $this->hasOne(Image::class, ['id' => 'image_id']);
    }

    public function getHintSkyObject()
    {
        return $this->hasOne(SkyObject::class, ['id' => 'hint_sky_object_id']);
    }

    public function getJob()
    {
        return $this->hasOne(Job::class, ['id' => 'job_id']);
    }

    public function isSolved(): bool
    {
        return $this->status === self::STATUS_SOLVED;
    }

    /** e.g. "05h 35m 17.3s" */
    public static function formatRa(?float $ra): string
    {
        if ($ra === null) {
            return '–';
        }
        $hours = $ra / 15;
        $h = (int)floor($hours);
        $m = (int)floor(($hours - $h) * 60);
        $s = (($hours - $h) * 60 - $m) * 60;
        if (round($s, 1) >= 60) {
            $s = 0;
            $m++;
        }
        if ($m >= 60) {
            $m = 0;
            $h = ($h + 1) % 24;
        }

        return sprintf('%02dh %02dm %04.1fs', $h, $m, $s);
    }

    /** e.g. "−05° 23′ 28″" */
    public static function formatDec(?float $dec): string
    {
        if ($dec === null) {
            return '–';
        }
        $sign = $dec < 0 ? '−' : '+';
        $abs = abs($dec);
        $d = (int)floor($abs);
        $m = (int)floor(($abs - $d) * 60);
        $s = (int)round((($abs - $d) * 60 - $m) * 60);
        if ($s >= 60) {
            $s = 0;
            $m++;
        }
        if ($m >= 60) {
            $m = 0;
            $d++;
        }

        return sprintf('%s%02d° %02d′ %02d″', $sign, $d, $m, $s);
    }

    /** a size in degrees, as arc minutes below 2 degrees, e.g. "48.2′" or "3.15°" */
    public static function formatAngle(?float $degrees): string
    {
        if ($degrees === null) {
            return '–';
        }

        return $degrees < 2
            ? number_format($degrees * 60, 1, ',', ' ') . '′'
            : number_format($degrees, 2, ',', ' ') . '°';
    }

    public function getFieldLabel(): string
    {
        return self::formatAngle($this->field_width) . ' × ' . self::formatAngle($this->field_height);
    }

    /** the field in Aladin Lite, on a sky survey, for comparing */
    public function getAladinUrl(): ?string
    {
        if (!$this->isSolved()) {
            return null;
        }

        return 'https://aladin.cds.unistra.fr/AladinLite/?' . http_build_query([
            'target' => sprintf('%.5f %+.5f', $this->ra, $this->dec),
            'fov' => round(max($this->field_width, $this->field_height) * 1.2, 4),
            'survey' => 'P/DSS2/color',
        ]);
    }
}
