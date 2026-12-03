<?php
namespace app\controllers;

use app\components\discoveries\Topic;
use app\components\discoveries\WorkshopAccess;
use app\components\discoveries\galaxy\GalaxyMorphology;
use app\components\discoveries\galaxy\Crop;
use app\components\discoveries\galaxy\Measures;
use app\components\Flash;
use app\components\science\Science;
use app\models\Image;
use app\models\Observe;
use app\models\science\Analysis;
use app\models\science\Job;
use app\models\SkyObject;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\db\Query;
use yii\filters\VerbFilter;
use yii\helpers\Url;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Műhely / Galaxismorfológia (`/muhely/galaxismorfologia`): the measured galaxies, and a page per galaxy
 * with its best image, the layers of the measurement and the comparison of its images. See README-muhely.md.
 */
class GalaxyMorphologyController extends Controller
{
    use WorkshopAccess;

    protected function topic(): ?Topic
    {
        return new GalaxyMorphology();
    }

    protected function adminActions(): array
    {
        return ['remeasure', 'enqueue'];
    }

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

    const PAGE_SIZE = 24;

    /**
     * The galaxies with at least one measured image, the most images first, paginated. `kereses` finds a galaxy by any
     * of its catalog numbers or by its nickname (SkyObject::aliasPattern()); the exact designation comes first.
     */
    public function actionIndex(string $kereses = '')
    {
        $search = trim($kereses);
        $pattern = $search === '' ? null : SkyObject::aliasPattern($search);

        $query = (new Query())
            ->select([
                'sky_object_id' => 'a.sky_object_id',
                'images' => 'count(*)',
                'best_score' => 'max(a.quality_score)',
                // the measurement of the best score
                'best_id' => new Expression('(array_agg(a.id ORDER BY a.quality_score DESC NULLS LAST))[1]'),
            ])
            ->from(['a' => Analysis::tableName()])
            ->innerJoin(['i' => Image::tableName()], 'i.id = a.image_id')
            ->innerJoin(['o' => Observe::tableName()], 'o.id = i.observe_id AND o.deleted_at IS NULL')
            ->where(['a.module' => Analysis::MODULE_GALAXY_MORPHOLOGY, 'a.status' => Analysis::STATUS_MEASURED])
            ->groupBy('a.sky_object_id');

        $order = ['images' => SORT_DESC, 'best_score' => SORT_DESC, 'sky_object_id' => SORT_ASC];

        if ($search !== '') {
            if ($pattern === null) {
                $query->andWhere('false');
            } else {
                $query->andWhere(['a.sky_object_id' => (new Query())
                    ->select('sky_object_id')
                    ->from('sky_object_aliases')
                    ->where(['like', 'alias', $pattern[1], false])]);
                // the object of exactly this designation (or nickname) first
                $query->addSelect(['exact' => new Expression(
                    'EXISTS (SELECT 1 FROM sky_object_aliases x WHERE x.sky_object_id = a.sky_object_id AND x.alias = :alias)',
                    [':alias' => $pattern[0]]
                )]);
                $order = ['exact' => SORT_DESC] + $order;
            }
        }

        $dataProvider = new ActiveDataProvider([
            'query' => $query->orderBy($order),
            'pagination' => ['pageSize' => self::PAGE_SIZE],
            'sort' => false,
        ]);
        $rows = $dataProvider->getModels();

        $objects = SkyObject::find()->where(['id' => array_column($rows, 'sky_object_id')])->indexBy('id')->all();
        $best = Analysis::find()
            ->select(['id', 'image_id', 'analysed_at'])
            ->where(['id' => array_column($rows, 'best_id')])
            ->indexBy('id')
            ->all();

        // the cut-out of the galaxy: made by the crop action on its first view
        $pictures = [];
        foreach ($best as $id => $analysis) {
            $pictures[$id] = Crop::exists($analysis) ? Crop::path($analysis) : Url::to(['crop', 'id' => $id]);
        }

        return $this->render('index', [
            'dataProvider' => $dataProvider,
            'search' => $search,
            'matches' => $pattern && $rows ? $this->matchedDesignations($rows, $pattern[1]) : [],
            'objects' => $objects,
            'pictures' => $pictures,
            'pending' => Job::find()->where(['kind' => Job::KIND_GALAXY_MORPHOLOGY,
                'status' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING]])->count(),
        ]);
    }

    /**
     * The catalog numbers the search found the galaxies by, to show the one searched for when the card shows another.
     * @param array[] $rows of the list
     * @param string $pattern LIKE pattern of the aliases
     * @return string[][] designations ("UGC 1234") by object id, nicknames are left out
     */
    private function matchedDesignations(array $rows, string $pattern): array
    {
        $aliases = (new Query())
            ->select(['sky_object_id', 'alias'])
            ->from('sky_object_aliases')
            ->where(['sky_object_id' => array_column($rows, 'sky_object_id')])
            ->andWhere(['like', 'alias', $pattern, false])
            ->orderBy(['alias' => SORT_ASC])
            ->all();

        $matches = [];
        foreach ($aliases as $alias) {
            $designation = SkyObject::formatDesignation($alias['alias']);
            if ($designation !== null) {
                $matches[$alias['sky_object_id']][] = $designation;
            }
        }

        return $matches;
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
     * The picture of a galaxy on the list (Crop): makes it and redirects to it, or to the thumbnail of the image if it
     * can not be made.
     */
    public function actionCrop(int $id)
    {
        $analysis = Analysis::find()->where(['id' => $id, 'status' => Analysis::STATUS_MEASURED])->with('image')->one();

        if ($analysis === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        if (Crop::create($analysis)) {
            return $this->redirect(Crop::path($analysis));
        }

        return $this->redirect(Science::previewPaths([$analysis->image_id])[$analysis->image_id] ?? $analysis->image->path);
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
