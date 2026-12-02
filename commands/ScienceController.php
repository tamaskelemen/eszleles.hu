<?php
namespace app\commands;

use app\components\science\FitsStorage;
use app\components\science\Science;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * The citizen science pipeline, see README-tudomany.md.
 */
class ScienceController extends Controller
{
    /**
     * Queues the plate solving of the deep sky images that have no result and are not queued yet (the old images, or
     * the ones uploaded while the feature was off). It can be run any time.
     */
    public function actionEnqueue()
    {
        $count = Science::enqueueMissing();
        $this->stdout("$count image(s) queued.\n");

        return ExitCode::OK;
    }

    /**
     * Queues the plate solving again of the images whose last result is a failure.
     */
    public function actionRetryFailed()
    {
        $count = Science::enqueueFailed();
        $this->stdout("$count image(s) queued.\n");

        return ExitCode::OK;
    }

    /**
     * Queues the galaxy measurements (Műhely, README-muhely.md) of the solved images that have none yet.
     * The worker queues them by itself after every new plate solving; this is for the images solved before.
     * @param int $all 1: all of them again, e.g. after a new version of the measuring
     */
    public function actionGalaxies($all = 0)
    {
        $count = Science::enqueueGalaxies((bool)$all);
        $this->stdout("$count measurement(s) queued.\n");

        return ExitCode::OK;
    }

    /**
     * Deletes the FITS files of the uploads left half way (the browser was closed during the upload) a day ago or
     * earlier (Műhely / Változócsillagok, README-valtozocsillagok.md). The list of the uploads does it too.
     */
    public function actionFitsCleanup()
    {
        $count = FitsStorage::cleanupAbandoned();
        $this->stdout("$count abandoned file(s) deleted.\n");

        return ExitCode::OK;
    }

    /**
     * Gives the rights of the worker's database role (science_worker), e.g. after creating it.
     */
    public function actionGrant()
    {
        $exists = Science::grant(Yii::$app->db, function ($message) {
            $this->stdout("$message\n");
        });

        return $exists ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }
}
