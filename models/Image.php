<?php

namespace app\models;

use app\models\Observe;
use Yii;

/**
 * This is the model class for table "images".
 *
 * @property int $id
 * @property string $path
 * @property int $observe_id
 * @property int|null $image_version_id
 * @property string $created_at
 * @property string $size
 * @property int|null $width known for the medium size only
 * @property int|null $height known for the medium size only
 *
 * @property ImageVersion $imageVersion
 */
class Image extends \yii\db\ActiveRecord
{
    const SUPPORTED_EXTENSIONS = 'jpg, jpeg, gif, png';

    const THUMBNAIL_WIDTH = 300;
    const THUMBNAIL_HEIGHT = 200;

    /** The medium size fits in this box, it is not cropped nor enlarged */
    const MEDIUM_WIDTH = 1280;
    const MEDIUM_HEIGHT = 1280;
    const MEDIUM_QUALITY = 82;

    const SIZE_ORIGINAL = "original";
    const SIZE_THUMBNAIL = "thumbnail";
    /** A JPEG for showing it big without loading the original, e.g. in the news feed */
    const SIZE_MEDIUM = "medium";

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'images';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['path', 'observe_id'], 'required'],
            [['observe_id'], 'default', 'value' => null],
            [['observe_id', 'image_version_id', 'width', 'height'], 'integer'],
            [['created_at'], 'safe'],
            [['path', 'size'], 'string', 'max' => 255],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'path' => 'Path',
            'observe_id' => 'Észlelés',
            'created_at' => 'Feltöltve',
            'size' => 'Méret',
        ];
    }

    /**
     * @return mixed
     */
    public static function getUploadSizeLimit()
    {
        $max_upload = (int)(ini_get('upload_max_filesize'));
        $max_post = (int)(ini_get('post_max_size'));
        $memory_limit = (int)(ini_get('memory_limit'));

        return min($max_upload, $max_post, $memory_limit);
    }

    /**
     * Makes the medium size of an original image: web/uploads/medium/<name of the original>.jpg and its row.
     *
     * @param Image $original
     * @return Image the medium one
     * @throws \Exception if the image can not be read or saved
     */
    public static function createMedium(Image $original)
    {
        $source = Yii::getAlias('@webroot') . $original->path;
        $path = '/uploads/medium/' . pathinfo($original->path, PATHINFO_FILENAME) . '.jpg';
        $destination = Yii::getAlias('@webroot') . $path;

        \yii\helpers\FileHelper::createDirectory(dirname($destination));
        list($width, $height) = self::resizeToFit($source, $destination, self::MEDIUM_WIDTH, self::MEDIUM_HEIGHT, self::MEDIUM_QUALITY);

        $medium = new Image();
        $medium->observe_id = $original->observe_id;
        $medium->image_version_id = $original->image_version_id;
        $medium->path = $path;
        $medium->size = self::SIZE_MEDIUM;
        $medium->width = $width;
        $medium->height = $height;

        if (!$medium->save()) {
            @unlink($destination);
            throw new \Exception('A közepes méretű kép mentése nem sikerült.');
        }

        return $medium;
    }

    /**
     * Shrinks an image to fit in a box (a smaller one is not enlarged) and saves it as a JPEG. Transparent parts
     * become black, like the sky.
     *
     * @param string $source file
     * @param string $destination file
     * @param int $maxWidth
     * @param int $maxHeight
     * @param int $quality of the JPEG, 0-100
     * @return int[] width and height of the result
     * @throws \Exception if the image can not be read or saved
     */
    public static function resizeToFit($source, $destination, $maxWidth, $maxHeight, $quality)
    {
        $size = @getimagesize($source);
        $readers = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/gif' => 'imagecreatefromgif'];
        if (function_exists('imagecreatefromwebp')) {
            $readers['image/webp'] = 'imagecreatefromwebp';
        }
        if ($size === false || !isset($readers[$size['mime']])) {
            throw new \Exception('A kép nem olvasható: ' . $source);
        }

        list($width, $height) = $size;
        $scale = min(1, $maxWidth / $width, $maxHeight / $height);
        $newWidth = max(1, (int)round($width * $scale));
        $newHeight = max(1, (int)round($height * $scale));

        $sourceImage = $readers[$size['mime']]($source);
        if ($sourceImage === false) {
            throw new \Exception('A kép nem olvasható: ' . $source);
        }

        $image = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 0));
        imagecopyresampled($image, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        // the big one is not needed any more, it can take most of the memory
        unset($sourceImage);

        imageinterlace($image, true);
        if (!imagejpeg($image, $destination, $quality)) {
            throw new \Exception('A kép nem menthető: ' . $destination);
        }

        return [$newWidth, $newHeight];
    }

    public static function resize_crop_image($max_width, $max_height, $source_file, $dst_dir, $quality = 100){
        $quality = 10;
        $imgsize = getimagesize($source_file);
        $width = $imgsize[0];
        $height = $imgsize[1];
        $mime = $imgsize['mime'];

        switch($mime){
            case 'image/gif':
                $image_create = "imagecreatefromgif";
                $image = "imagegif";
                break;

            case 'image/png':
                $image_create = "imagecreatefrompng";
                $image = "imagepng";
                $quality = 9;
                break;

            case 'image/jpeg':
                $image_create = "imagecreatefromjpeg";
                $image = "imagejpeg";
                $quality = 100;
                break;



            default:
                return false;
                break;
        }

        $dst_img = imagecreatetruecolor($max_width, $max_height);
        $src_img = $image_create($source_file);

        $width_new = (int) round($height * $max_width / $max_height);
        $height_new = (int) round($width * $max_height / $max_width);
        //if the new width is greater than the actual width of the image, then the height is too large and the rest cut off, or vice versa
        if($width_new > $width){
            //cut point by height
            $h_point = intdiv($height - $height_new, 2);
            //copy image
            imagecopyresampled($dst_img, $src_img, 0, 0, 0, $h_point, $max_width, $max_height, $width, $height_new);
        }else{
            //cut point by width
            $w_point = intdiv($width - $width_new, 2);
            imagecopyresampled($dst_img, $src_img, 0, 0, $w_point, 0, $max_width, $max_height, $width_new, $height);
        }

        $image($dst_img, $dst_dir, $quality);

        if($dst_img)imagedestroy($dst_img);
        if($src_img)imagedestroy($src_img);
    }

    public function getObserve()
    {
        return $this->hasOne(Observe::class, ['id' => 'observe_id']);
    }

    public function getImageVersion()
    {
        return $this->hasOne(ImageVersion::class, ['id' => 'image_version_id']);
    }

    /**
     * {@inheritdoc}
     * @return ImagesQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new ImagesQuery(get_called_class());
    }
}
