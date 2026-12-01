<?php
namespace app\controllers;

use app\components\discoveries\AdminOnly;
use app\components\discoveries\galaxy\Measures;
use app\components\Flash;
use app\components\science\Science;
use app\models\Image;
use app\models\Observe;
use app\models\science\Analysis;
use app\models\science\Job;
use app\models\SkyObject;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Felfedezések / Galaxismorfológia (`/felfedezesek/galaxismorfologia`): the measured galaxies, and a page per galaxy
 * with its best image, the layers of the measurement and the comparison of its images. See README-felfedezesek.md.
 */
class GalaxyMorphologyController extends Controller
{
    use AdminOnly;

    public function behaviors()
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'remeasure' => ['POST'],
                    'enqueue' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * The galaxies with at least one measured image, the most images first.
     */
    public function actionIndex()
    {
        $rows = (new Query())
            ->select([
                'sky_object_id' => 'a.sky_object_id',
                'images' => 'count(*)',
                'best_score' => 'max(a.quality_score)',
                // the image of the best score
                'best_image_id' => new Expression('(array_agg(a.image_id ORDER BY a.quality_score DESC NULLS LAST))[1]'),
            ])
            ->from(['a' => Analysis::tableName()])
            ->innerJoin(['i' => Image::tableName()], 'i.id = a.image_id')
            ->innerJoin(['o' => Observe::tableName()], 'o.id = i.observe_id AND o.deleted_at IS NULL')
            ->where(['a.module' => Analysis::MODULE_GALAXY_MORPHOLOGY, 'a.status' => Analysis::STATUS_MEASURED])
            ->groupBy('a.sky_object_id')
            ->orderBy(['images' => SORT_DESC, 'best_score' => SORT_DESC])
            ->all();

        $objects = SkyObject::find()->where(['id' => array_column($rows, 'sky_object_id')])->indexBy('id')->all();

        return $this->render('index', [
            'rows' => $rows,
            'objects' => $objects,
            'previews' => Science::previewPaths(array_column($rows, 'best_image_id')),
            'pending' => Job::find()->where(['kind' => Job::KIND_GALAXY_MORPHOLOGY,
                'status' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING]])->count(),
        ]);
    }

    /**
     * One galaxy: the best image (or the chosen one, `kep` = analysis id) with the layers, its measures in the three
     * categories, and the comparison of all its images.
     */
    public function actionView(int $id, ?int $kep = null)
    {
        $object = SkyObject::findOne($id);

        if ($object === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        /** @var Analysis[] $analyses */
        $analyses = Analysis::find()
            ->alias('a')
            ->innerJoin(['i' => Image::tableName()], 'i.id = a.image_id')
            ->innerJoin(['o' => Observe::tableName()], 'o.id = i.observe_id AND o.deleted_at IS NULL')
            ->where(['a.module' => Analysis::MODULE_GALAXY_MORPHOLOGY, 'a.sky_object_id' => $id])
            ->with(['measurements', 'image'])
            ->orderBy(new Expression('a.quality_score DESC NULLS LAST, a.id'))
            ->all();

        $measured = array_values(array_filter($analyses, function (Analysis $a) {
            return $a->isMeasured();
        }));

        if (!$measured) {
            throw new NotFoundHttpException('Ennek az objektumnak még nincs mért képe');
        }

        $selected = $measured[0];
        foreach ($measured as $analysis) {
            if ($analysis->id === $kep) {
                $selected = $analysis;
            }
        }

        $imageIds = array_map(function (Analysis $a) { return $a->image_id; }, $analyses);

        return $this->render('view', [
            'object' => $object,
            'analyses' => $analyses,
            'measured' => $measured,
            'selected' => $selected,
            'best' => $measured[0],
            'consensus' => Measures::consensus($measured),
            'viewerImage' => $this->viewerImage($selected),
            'previews' => Science::previewPaths($imageIds),
            'observations' => Science::observationsOfImages($imageIds),
            'details' => (new Query())
                ->select(['image_id' => 'i.id', 'o.date', 'o.telescope', 'o.camera'])
                ->from(['i' => Image::tableName()])
                ->innerJoin(['o' => Observe::tableName()], 'o.id = i.observe_id')
                ->where(['i.id' => $imageIds])
                ->indexBy('image_id')
                ->all(),
            'pending' => Job::find()->where(['kind' => Job::KIND_GALAXY_MORPHOLOGY, 'sky_object_id' => $id,
                'status' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING]])->count(),
        ]);
    }

    /**
     * Measures the galaxy again: on one image (`kep` = image id), or on all of its images.
     */
    public function actionRemeasure(int $id, ?int $kep = null)
    {
        if (SkyObject::findOne($id) === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        if ($kep !== null) {
            $count = Science::enqueue(Job::KIND_GALAXY_MORPHOLOGY, $kep, Job::REASON_MANUAL, Job::PRIORITY_MANUAL,
                Yii::$app->user->id, $id) ? 1 : 0;
        } else {
            $count = Science::enqueueGalaxies(true, Job::REASON_MANUAL, Yii::$app->user->id, $id);
        }

        $count ? Flash::addSuccess("$count mérés bekerült a sorba, a feldolgozó hamarosan elvégzi.")
            : Flash::addWarning('A mérés már a sorban van.');

        return $this->redirect(['view', 'id' => $id]);
    }

    /**
     * Queues the measurements of the solved images that have none yet (as `php yii science/galaxies`).
     */
    public function actionEnqueue()
    {
        $count = Science::enqueueGalaxies(false, Job::REASON_BACKFILL, Yii::$app->user->id);
        Flash::addSuccess("$count mérés bekerült a sorba.");

        return $this->redirect(['index']);
    }

    /**
     * The picture under the layers: the medium size when the whole cut-out fits it well, the original when the
     * galaxy is a small part of a big image. The layers are in the pixels of the original either way.
     * @return string|null
     */
    private function viewerImage(Analysis $analysis)
    {
        $image = $analysis->image;
        [$width] = $analysis->overlays['size'] ?? [null];
        $region = $analysis->region;

        if ($image->image_version_id && $width && $region && ($region[2] - $region[0]) > $width * 0.5) {
            $medium = Image::find()
                ->select('path')
                ->where(['image_version_id' => $image->image_version_id, 'size' => Image::SIZE_MEDIUM])
                ->scalar();
            if ($medium) {
                return $medium;
            }
        }

        return $image->path;
    }
}
