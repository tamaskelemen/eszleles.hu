<?php

namespace app\components\discoveries\galaxy;

use app\models\Image;
use app\models\science\Analysis;
use Yii;
use yii\helpers\FileHelper;

/**
 * The picture of a galaxy on the list: its measured ellipse cut out of the original image, 4:3, made when it is first
 * needed and kept in web/uploads/science/galaxies/. The name has the time of the measurement, so a new measurement
 * gets a new picture (the old one is deleted).
 */
class Crop
{
    const WIDTH = 480;
    const HEIGHT = 360;
    const QUALITY = 85;
    /** the height of the cut-out, in major semi-axes: the galaxy with some sky around it */
    const MARGIN = 2.6;
    /** the smallest cut-out, pixels of the original (a smaller galaxy would only be blurred) */
    const MIN_HEIGHT = 90;
    /** bigger originals are not read (the memory of PHP), their thumbnail is shown */
    const MAX_PIXELS = 80000000;

    const DIRECTORY = '/uploads/science/galaxies';

    /** @return string the web path of the picture, whether it exists or not */
    public static function path(Analysis $analysis): string
    {
        return self::DIRECTORY . '/' . $analysis->id . '-' . strtotime($analysis->analysed_at) . '.jpg';
    }

    public static function exists(Analysis $analysis): bool
    {
        return is_file(Yii::getAlias('@webroot') . self::path($analysis));
    }

    /**
     * Makes the picture if it does not exist yet.
     * @return bool whether it exists now
     */
    public static function create(Analysis $analysis): bool
    {
        if (self::exists($analysis)) {
            return true;
        }

        $ellipse = $analysis->overlays['ellipse'] ?? null;
        /** @var Image|null $image */
        $image = $analysis->image;
        $source = $image ? Yii::getAlias('@webroot') . $image->path : null;
        $size = $source ? @getimagesize($source) : false;
        $readers = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/gif' => 'imagecreatefromgif'];

        if (!$ellipse || $size === false || !isset($readers[$size['mime']]) || $size[0] * $size[1] > self::MAX_PIXELS) {
            return false;
        }

        [$width, $height] = $size;
        // 4:3 around the center, shifted (not shrunk) to stay on the image
        $h = min(max(self::MARGIN * $ellipse['a'], self::MIN_HEIGHT), $height, $width * 3 / 4);
        $w = $h * 4 / 3;
        $x = min(max($ellipse['x'] - $w / 2, 0), $width - $w);
        $y = min(max($ellipse['y'] - $h / 2, 0), $height - $h);

        $sourceImage = @$readers[$size['mime']]($source);
        if ($sourceImage === false) {
            return false;
        }

        $scale = min(1, self::WIDTH / $w);
        $outWidth = max(1, (int)round($w * $scale));
        $outHeight = max(1, (int)round($h * $scale));
        $crop = imagecreatetruecolor($outWidth, $outHeight);
        imagefill($crop, 0, 0, imagecolorallocate($crop, 0, 0, 0));
        imagecopyresampled($crop, $sourceImage, 0, 0, (int)round($x), (int)round($y), $outWidth, $outHeight,
            (int)round($w), (int)round($h));
        imagedestroy($sourceImage);

        $destination = Yii::getAlias('@webroot') . self::path($analysis);
        FileHelper::createDirectory(dirname($destination));
        // the pictures of the earlier measurements
        foreach (glob(dirname($destination) . '/' . $analysis->id . '-*.jpg') ?: [] as $old) {
            @unlink($old);
        }
        $saved = imagejpeg($crop, $destination, self::QUALITY);
        imagedestroy($crop);

        return $saved;
    }
}
