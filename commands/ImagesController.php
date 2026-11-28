<?php
namespace app\commands;

use app\models\Image;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Query;

/**
 * Sizes of the uploaded observation images.
 */
class ImagesController extends Controller
{
    /**
     * Makes the missing medium sizes (Image::SIZE_MEDIUM) of the uploaded images, the new uploads get it at once.
     * It can be run any time, it only does what is missing.
     */
    public function actionMedium()
    {
        Yii::setAlias('@webroot', Yii::getAlias('@app/web'));

        $hasMedium = (new Query())
            ->from(['m' => Image::tableName()])
            ->andWhere('m.image_version_id = images.image_version_id')
            ->andWhere(['m.size' => Image::SIZE_MEDIUM]);

        $originals = Image::find()
            ->andWhere(['size' => Image::SIZE_ORIGINAL])
            ->andWhere(['not', ['image_version_id' => null]])
            ->andWhere(['not exists', $hasMedium])
            ->orderBy(['id' => SORT_DESC]);

        $done = 0;
        $failed = 0;
        foreach ($originals->each(100) as $original) {
            try {
                Image::createMedium($original);
                $done++;
            } catch (\Exception $e) {
                $failed++;
                $this->stderr("#{$original->id} {$original->path}: {$e->getMessage()}\n");
            }
        }

        $this->stdout("$done made, $failed failed.\n");

        return $failed ? ExitCode::UNSPECIFIED_ERROR : ExitCode::OK;
    }
}
