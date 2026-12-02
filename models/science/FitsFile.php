<?php

namespace app\models\science;

use yii\db\ActiveRecord;

/**
 * One uploaded FITS file of Műhely / Változócsillagok (`science.fits_files`), processed by the worker (the `fits_file`
 * job, `science/worker/fitsjob.py`) and then deleted; the header values, the plate solving and the preview stay. See
 * README-valtozocsillagok.md.
 *
 * @property int $id
 * @property int $upload_id
 * @property string $original_name
 * @property int $size_bytes
 * @property int $received_bytes
 * @property string|null $path relative to the FITS directory (FitsStorage), null once deleted
 * @property string $status see STATUS_*
 * @property string|null $stage what the worker does now: header / plate_solve / preview
 * @property string|null $message for the uploader (Hungarian)
 * @property array|null $header the kept header values (never the site, the observer or serial numbers)
 * @property string|null $date_obs
 * @property string|null $mid_time the middle of the exposure
 * @property bool|null $mid_time_exact false for a stack (estimated from the frame count and exposure)
 * @property double|null $exposure seconds (of one frame of a stack)
 * @property int|null $stack_count
 * @property string|null $instrument
 * @property string|null $telescope
 * @property string|null $filter
 * @property string|null $bayer_pattern
 * @property string|null $data_kind cfa / rgb / mono
 * @property int|null $width of the processed pixels (a raw colour frame is 2×2 binned)
 * @property int|null $height
 * @property int|null $binning
 * @property double|null $header_scale ″/px from the pixel size and the focal length of the header
 * @property double|null $header_ra
 * @property double|null $header_dec
 * @property string|null $solve_status solved / failed
 * @property string|null $solve_hint what found it: header / target / scale / blind
 * @property double|null $ra
 * @property double|null $dec
 * @property double|null $field_width degrees
 * @property double|null $field_height
 * @property double|null $radius
 * @property double|null $pixel_scale ″/px
 * @property double|null $orientation the direction of the top of the image, degrees east of north
 * @property bool|null $mirrored
 * @property array|null $corners
 * @property string|null $wcs
 * @property string|null $index_name
 * @property string|null $preview_path relative to the FITS directory
 * @property string|null $thumbnail_path
 * @property string|null $fits_deleted_at
 * @property int|null $pipeline_version
 * @property int|null $duration_ms
 * @property string|null $processed_at
 * @property string $created_at
 * @property string|null $phot_status the photometry: measured (linear) / estimated (rank-based) / failed / skipped
 * @property string|null $phot_band AAVSO code: TG, V, CV
 * @property double|null $linearity_slope of instrumental magnitude against Gaia V
 * @property double|null $linearity_slope_error
 * @property double|null $linearity_scatter mag, of the comparison stars around the fit
 * @property bool|null $stretch_inverted Siril's stretch (HISTORY) was undone
 * @property double|null $fwhm pixels
 * @property double|null $aperture radius, pixels
 * @property double|null $limiting_mag at S/N 5
 * @property int|null $comparison_count
 * @property int|null $variable_count
 * @property array|null $photometry the details: fit, noise, aperture, comparisons [gaia id, x, y, V, BP−RP, m, used]
 *
 * @property FitsUpload $upload
 * @property Job|null $lastJob
 * @property VariableMeasurement[] $measurements
 */
class FitsFile extends ActiveRecord
{
    const STATUS_UPLOADING = 'uploading';
    const STATUS_QUEUED = 'queued';
    const STATUS_PROCESSING = 'processing';
    const STATUS_DONE = 'done';
    const STATUS_FAILED = 'failed';

    /** the ones the worker has not finished yet */
    const PENDING = [self::STATUS_UPLOADING, self::STATUS_QUEUED, self::STATUS_PROCESSING];

    public static function tableName()
    {
        return 'science.fits_files';
    }

    public function getUpload()
    {
        return $this->hasOne(FitsUpload::class, ['id' => 'upload_id']);
    }

    public function getLastJob()
    {
        return $this->hasOne(Job::class, ['fits_file_id' => 'id'])->orderBy(['id' => SORT_DESC]);
    }

    public function getMeasurements()
    {
        return $this->hasMany(VariableMeasurement::class, ['fits_file_id' => 'id']);
    }

    public static function getPhotStatusLabels(): array
    {
        return [
            'measured' => 'mért',
            'estimated' => 'becsült',
            'failed' => 'nem sikerült',
            'skipped' => 'kihagyva',
        ];
    }

    const PHOT_STATUS_CLASSES = [
        'measured' => 'success',
        'estimated' => 'warning',
        'failed' => 'danger',
        'skipped' => 'secondary',
    ];

    public static function getStatusLabels(): array
    {
        return [
            self::STATUS_UPLOADING => 'Feltöltés alatt',
            self::STATUS_QUEUED => 'Sorban',
            self::STATUS_PROCESSING => 'Feldolgozás',
            self::STATUS_DONE => 'Kész',
            self::STATUS_FAILED => 'Hiba',
        ];
    }

    /** Bootstrap colors of the statuses */
    const STATUS_CLASSES = [
        self::STATUS_UPLOADING => 'secondary',
        self::STATUS_QUEUED => 'secondary',
        self::STATUS_PROCESSING => 'primary',
        self::STATUS_DONE => 'success',
        self::STATUS_FAILED => 'danger',
    ];

    public static function getStageLabels(): array
    {
        return [
            'header' => 'fejléc',
            'plate_solve' => 'plate solving',
            'photometry' => 'fotometria',
            'preview' => 'előnézet',
        ];
    }

    public static function getDataKindLabels(): array
    {
        return [
            'cfa' => 'nyers színes (Bayer)',
            'rgb' => 'színes (RGB)',
            'mono' => 'fekete-fehér',
        ];
    }

    public static function getSolveHintLabels(): array
    {
        return [
            'header' => 'a fejléc pozíciója körül',
            'target' => 'a célcsillag körül',
            'scale' => 'az egész égen, a fejléc léptékével',
            'blind' => 'az egész égen',
        ];
    }

    public function getStatusLabel(): string
    {
        $label = self::getStatusLabels()[$this->status] ?? $this->status;
        if ($this->status === self::STATUS_PROCESSING && $this->stage) {
            $label .= ': ' . (self::getStageLabels()[$this->stage] ?? $this->stage);
        }
        return $label;
    }

    public function isPending(): bool
    {
        return in_array($this->status, self::PENDING, true);
    }

    public function isSolved(): bool
    {
        return $this->solve_status === 'solved';
    }
}
