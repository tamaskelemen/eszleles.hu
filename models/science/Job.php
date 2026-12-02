<?php

namespace app\models\science;

use app\models\Image;
use app\models\SkyObject;
use app\models\User;
use yii\db\ActiveRecord;

/**
 * A job of the citizen science pipeline in the queue (`science.jobs`), done by the Python worker, see
 * README-tudomany.md. Inserting one (or setting it back to queued) wakes the worker up at commit.
 *
 * @property int $id
 * @property string $kind
 * @property int|null $image_id
 * @property int|null $sky_object_id the object of the image the job is about (a galaxy measurement)
 * @property int|null $fits_file_id the uploaded FITS file of Műhely / Változócsillagok the job is about
 * @property string $status
 * @property int $priority smaller is sooner
 * @property string $reason
 * @property int|null $requested_by
 * @property int $attempts
 * @property int $max_attempts
 * @property string $run_after
 * @property string|null $worker
 * @property string $created_at
 * @property string|null $started_at
 * @property string|null $finished_at
 * @property int|null $duration_ms
 * @property string|null $result e.g. "solved" / "failed" of a plate solving
 * @property string|null $error
 * @property string|null $log the output of the job
 *
 * @property Image|null $image
 * @property User|null $requester
 * @property PlateSolution|null $plateSolution
 * @property SkyObject|null $skyObject
 * @property FitsFile|null $fitsFile
 */
class Job extends ActiveRecord
{
    const KIND_PLATE_SOLVE = 'plate_solve';
    /** one galaxy of a solved image, queued by the worker after the plate solving, see README-muhely.md */
    const KIND_GALAXY_MORPHOLOGY = 'galaxy_morphology';
    /** an uploaded FITS file of Műhely / Változócsillagok, see README-valtozocsillagok.md */
    const KIND_FITS_FILE = 'fits_file';

    const STATUS_QUEUED = 'queued';
    const STATUS_RUNNING = 'running';
    const STATUS_DONE = 'done';
    const STATUS_FAILED = 'failed';
    const STATUS_CANCELLED = 'cancelled';

    /** a new upload */
    const REASON_UPLOAD = 'upload';
    /** the old images, `php yii science/enqueue` or the button of the admin */
    const REASON_BACKFILL = 'backfill';
    /** the failed ones again */
    const REASON_RETRY = 'retry';
    /** an admin asked for one image */
    const REASON_MANUAL = 'manual';

    const PRIORITY_UPLOAD = 0;
    const PRIORITY_MANUAL = 0;
    const PRIORITY_BACKFILL = 10;

    public static function tableName()
    {
        return 'science.jobs';
    }

    public function rules()
    {
        return [
            [['kind', 'reason'], 'required'],
            [['image_id', 'sky_object_id', 'fits_file_id', 'priority', 'requested_by'], 'integer'],
        ];
    }

    public static function getKindLabels(): array
    {
        return [
            self::KIND_PLATE_SOLVE => 'Plate solving',
            self::KIND_GALAXY_MORPHOLOGY => 'Galaxismorfológia',
            self::KIND_FITS_FILE => 'FITS-feldolgozás',
        ];
    }

    public static function getStatusLabels(): array
    {
        return [
            self::STATUS_QUEUED => 'Várakozik',
            self::STATUS_RUNNING => 'Fut',
            self::STATUS_DONE => 'Kész',
            self::STATUS_FAILED => 'Hiba',
            self::STATUS_CANCELLED => 'Törölve',
        ];
    }

    public static function getReasonLabels(): array
    {
        return [
            self::REASON_UPLOAD => 'Új feltöltés',
            self::REASON_BACKFILL => 'Régi kép',
            self::REASON_RETRY => 'Újrapróbálás',
            self::REASON_MANUAL => 'Kézi indítás',
        ];
    }

    /** Bootstrap colors of the statuses */
    const STATUS_CLASSES = [
        self::STATUS_QUEUED => 'secondary',
        self::STATUS_RUNNING => 'primary',
        self::STATUS_DONE => 'success',
        self::STATUS_FAILED => 'danger',
        self::STATUS_CANCELLED => 'light',
    ];

    public function getKindLabel(): string
    {
        return self::getKindLabels()[$this->kind] ?? $this->kind;
    }

    public function getStatusLabel(): string
    {
        return self::getStatusLabels()[$this->status] ?? $this->status;
    }

    public function getReasonLabel(): string
    {
        return self::getReasonLabels()[$this->reason] ?? $this->reason;
    }

    public function getImage()
    {
        return $this->hasOne(Image::class, ['id' => 'image_id']);
    }

    public function getRequester()
    {
        return $this->hasOne(User::class, ['id' => 'requested_by']);
    }

    public function getPlateSolution()
    {
        return $this->hasOne(PlateSolution::class, ['image_id' => 'image_id']);
    }

    public function getSkyObject()
    {
        return $this->hasOne(SkyObject::class, ['id' => 'sky_object_id']);
    }

    public function getFitsFile()
    {
        return $this->hasOne(FitsFile::class, ['id' => 'fits_file_id']);
    }

    public function canBeCancelled(): bool
    {
        // a FITS file would stay in the upload directory: its upload is deleted instead
        return $this->status === self::STATUS_QUEUED && $this->fits_file_id === null;
    }
}
