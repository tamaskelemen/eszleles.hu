<?php

namespace app\models;

use app\components\news\SkyEventNews;
use Yii;
use yii\db\Expression;
use yii\helpers\FileHelper;
use yii\web\UploadedFile;

/**
 * This is the model class for table "sky_events".
 *
 * A celestial event added by the admin. Saving it puts it in the news feed (a warning on the morning of the day and
 * an item at its time), see SkyEventNews.
 *
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property string $event_at Budapest time
 * @property string|null $link_url
 * @property string|null $image_path a JPEG fitting IMAGE_SIZE × IMAGE_SIZE
 * @property int|null $image_width
 * @property int|null $image_height
 * @property int|null $created_by
 * @property string $created_at
 * @property string $updated_at
 */
class SkyEvent extends \yii\db\ActiveRecord
{
    const IMAGE_SIZE = 1280;
    const IMAGE_DIR = '/uploads/events';

    /** @var string|null the time in the format of an <input type="datetime-local"> */
    public $eventAtInput;

    /** @var UploadedFile|null */
    public $imageFile;

    /** @var bool whether the image is removed */
    public $removeImage = false;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'sky_events';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['title', 'eventAtInput'], 'required', 'message' => 'A mező kitöltése kötelező!'],
            [['title'], 'string', 'max' => 120],
            [['description'], 'string'],
            [['eventAtInput'], 'datetime', 'format' => 'php:Y-m-d\TH:i', 'message' => 'Adj meg egy időpontot!'],
            [['link_url'], 'url', 'defaultScheme' => 'https', 'message' => 'Ez nem egy érvényes link.'],
            [['link_url'], 'string', 'max' => 255],
            [['imageFile'], 'image', 'skipOnEmpty' => true, 'extensions' => 'jpg, jpeg, png, gif'],
            [['removeImage'], 'boolean'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'title' => 'Cím',
            'description' => 'Leírás',
            'event_at' => 'Időpont',
            'eventAtInput' => 'Időpont (budapesti idő)',
            'link_url' => 'Link a részletekhez',
            'imageFile' => 'Kép',
            'removeImage' => 'Kép törlése',
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function afterFind()
    {
        parent::afterFind();
        $this->eventAtInput = date('Y-m-d\TH:i', strtotime($this->event_at));
    }

    /**
     * Saves the event with its image and puts it in the news feed.
     *
     * @return bool false if it is not valid
     * @throws \Exception if the image or the news items can not be saved
     */
    public function saveWithNews()
    {
        $this->imageFile = UploadedFile::getInstance($this, 'imageFile');
        if (!$this->validate()) {
            return false;
        }

        $this->event_at = date('Y-m-d H:i:00', strtotime($this->eventAtInput));
        $this->updated_at = new Expression('now()');
        if ($this->isNewRecord) {
            $this->created_by = Yii::$app->has('user') ? Yii::$app->user->id : null;
        }

        $transaction = Yii::$app->db->beginTransaction();
        $newFile = null;
        $oldFile = $this->image_path;

        try {
            $this->save(false);

            if ($this->imageFile !== null) {
                $path = self::IMAGE_DIR . '/' . $this->id . '-' . time() . '.jpg';
                $newFile = Yii::getAlias('@webroot') . $path;
                FileHelper::createDirectory(dirname($newFile));
                list($width, $height) = Image::resizeToFit($this->imageFile->tempName, $newFile, self::IMAGE_SIZE, self::IMAGE_SIZE, Image::MEDIUM_QUALITY);
                $this->updateAttributes(['image_path' => $path, 'image_width' => $width, 'image_height' => $height]);
            } elseif ($this->removeImage) {
                $this->updateAttributes(['image_path' => null, 'image_width' => null, 'image_height' => null]);
            }

            SkyEventNews::sync($this);
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollBack();
            if ($newFile !== null) {
                @unlink($newFile);
            }
            throw $e;
        }

        if ($oldFile !== null && $oldFile !== $this->image_path) {
            @unlink(Yii::getAlias('@webroot') . $oldFile);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function afterDelete()
    {
        parent::afterDelete();

        SkyEventNews::forget($this);
        if ($this->image_path !== null) {
            @unlink(Yii::getAlias('@webroot') . $this->image_path);
        }
    }

    /**
     * @return \yii\db\ActiveQuery|UsersQuery
     */
    public function getCreator()
    {
        return $this->hasOne(User::class, ['id' => 'created_by']);
    }
}
