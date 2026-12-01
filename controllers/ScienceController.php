<?php
namespace app\controllers;

use app\components\Flash;
use app\components\science\Science;
use app\models\Image;
use app\models\Observe;
use app\models\science\Analysis;
use app\models\science\Job;
use app\models\science\LogEntry;
use app\models\science\PlateSolution;
use app\models\science\Worker;
use app\models\User;
use Yii;
use yii\data\ActiveDataProvider;
use yii\data\Pagination;
use yii\db\Query;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * "Tudomány", the admin area of the citizen science pipeline (`/admin/tudomany`, admins only), see
 * README-tudomany.md: the workers, the queue, the jobs with their output, the results and the log.
 */
class ScienceController extends Controller
{
    public function behaviors()
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'rerun' => ['POST'],
                    'cancel' => ['POST'],
                    'enqueue-missing' => ['POST'],
                    'retry-failed' => ['POST'],
                ],
            ],
        ];
    }

    public function beforeAction($action)
    {
        /** @var User|null $user */
        $user = Yii::$app->user->getIdentity();

        if ($user === null || !$user->isAdmin()) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        $this->layout = 'mainAdmin';
        return parent::beforeAction($action);
    }

    /**
     * The overview: the workers, the queue, how far the images are, the latest uploads and jobs, the latest log.
     */
    public function actionIndex()
    {
        $counts = (new Query())
            ->select(['count' => 'count(*)', 'status'])
            ->from(Job::tableName())
            ->groupBy('status')
            ->indexBy('status')
            ->column();

        $queuedByReason = (new Query())
            ->select(['count' => 'count(*)', 'reason'])
            ->from(Job::tableName())
            ->where(['status' => Job::STATUS_QUEUED])
            ->groupBy('reason')
            ->indexBy('reason')
            ->column();

        $last24h = (new Query())
            ->select([
                'done' => "count(*) FILTER (WHERE status = 'done')",
                'failed' => "count(*) FILTER (WHERE status = 'failed')",
                'solved' => "count(*) FILTER (WHERE result = 'solved')",
                'avg_ms' => "avg(duration_ms) FILTER (WHERE status = 'done')",
            ])
            ->from(Job::tableName())
            ->where(['>', 'finished_at', new \yii\db\Expression("now() - interval '24 hours'")])
            ->one();

        // an estimate for the rest of the queue: the average of the latest 50 jobs
        $avgMs = (new Query())
            ->from(['j' => (new Query())
                ->select('duration_ms')
                ->from(Job::tableName())
                ->where(['status' => Job::STATUS_DONE])
                ->andWhere(['not', ['duration_ms' => null]])
                ->orderBy(['finished_at' => SORT_DESC])
                ->limit(50)])
            ->average('duration_ms');

        $total = (int)Science::imagesQuery()->count();
        $results = (new Query())
            ->select([
                'solved' => "count(*) FILTER (WHERE ps.status = 'solved')",
                'failed' => "count(*) FILTER (WHERE ps.status = 'failed')",
                'hint_in_field' => "count(*) FILTER (WHERE ps.hint_in_field)",
                'hint_not_in_field' => "count(*) FILTER (WHERE ps.hint_in_field = false)",
            ])
            ->from(['ps' => PlateSolution::tableName()])
            ->innerJoin(['i' => Science::imagesQuery()], 'i.id = ps.image_id')
            ->one();

        $workers = Worker::find()->orderBy(['name' => SORT_ASC])->all();
        $running = Job::find()->where(['status' => Job::STATUS_RUNNING])->with('image')->all();

        $uploads = Job::find()
            ->where(['reason' => Job::REASON_UPLOAD])
            ->orderBy(['id' => SORT_DESC])
            ->limit(10)
            ->with(['image', 'plateSolution'])
            ->all();

        $recent = Job::find()
            ->where(['status' => [Job::STATUS_DONE, Job::STATUS_FAILED]])
            ->orderBy(['finished_at' => SORT_DESC])
            ->limit(10)
            ->with(['image', 'plateSolution'])
            ->all();

        $log = LogEntry::find()->orderBy(['id' => SORT_DESC])->limit(8)->all();

        return $this->render('//science/index', [
            'counts' => $counts,
            'queuedByReason' => $queuedByReason,
            'last24h' => $last24h,
            'avgMs' => $avgMs === null ? null : (float)$avgMs,
            'total' => $total,
            'results' => $results,
            'workers' => $workers,
            'running' => $running,
            'uploads' => $uploads,
            'recent' => $recent,
            'log' => $log,
            'previews' => Science::previewPaths(array_merge(
                array_map(function (Job $job) { return $job->image_id; }, array_merge($running, $uploads, $recent))
            )),
            'observations' => Science::observationsOfImages(array_map(function (Job $job) {
                return $job->image_id;
            }, array_merge($running, $uploads, $recent))),
        ]);
    }

    /**
     * The jobs, newest first, filtered by status, kind, reason.
     */
    public function actionJobs($status = null, $reason = null, $kind = null)
    {
        $query = Job::find()->with(['image', 'plateSolution', 'skyObject'])->orderBy(['id' => SORT_DESC]);
        $query->andFilterWhere(['status' => $status, 'reason' => $reason, 'kind' => $kind]);

        $dataProvider = new ActiveDataProvider(['query' => $query, 'pagination' => ['pageSize' => 50], 'sort' => false]);
        $jobs = $dataProvider->getModels();
        $imageIds = array_map(function (Job $job) { return $job->image_id; }, $jobs);

        return $this->render('//science/jobs', [
            'dataProvider' => $dataProvider,
            'status' => $status,
            'reason' => $reason,
            'kind' => $kind,
            'previews' => Science::previewPaths($imageIds),
            'observations' => Science::observationsOfImages($imageIds),
        ]);
    }

    public function actionJob(int $id)
    {
        $job = Job::find()->where(['id' => $id])->with(['image', 'requester', 'skyObject'])->one();

        if ($job === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $this->render('//science/job', [
            'job' => $job,
            'observation' => $job->image_id ? (Science::observationsOfImages([$job->image_id])[$job->image_id] ?? null) : null,
        ]);
    }

    /**
     * The plate solving results, newest first. Filters: status (solved / failed), the identified object (in the
     * field, not in the field: a wrong identification or a wrong solution, no object).
     */
    public function actionResults($status = null, $hint = null)
    {
        $query = PlateSolution::find()
            ->alias('ps')
            ->innerJoin(['i' => Science::imagesQuery()], 'i.id = ps.image_id')
            ->with(['hintSkyObject'])
            ->orderBy(['ps.solved_at' => SORT_DESC]);
        $query->andFilterWhere(['ps.status' => $status]);

        if ($hint === 'in') {
            $query->andWhere(['ps.hint_in_field' => true]);
        } elseif ($hint === 'out') {
            $query->andWhere(['ps.hint_in_field' => false]);
        } elseif ($hint === 'none') {
            $query->andWhere(['ps.hint_sky_object_id' => null]);
        }

        $dataProvider = new ActiveDataProvider(['query' => $query, 'pagination' => ['pageSize' => 50], 'sort' => false]);
        $imageIds = array_map(function (PlateSolution $s) { return $s->image_id; }, $dataProvider->getModels());

        return $this->render('//science/results', [
            'dataProvider' => $dataProvider,
            'status' => $status,
            'hint' => $hint,
            'previews' => Science::previewPaths($imageIds),
            'observations' => Science::observationsOfImages($imageIds),
        ]);
    }

    /**
     * Everything about one image: the result, the field on a sky survey, its jobs.
     */
    public function actionImage(int $id)
    {
        $image = Image::findOne($id);

        if ($image === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        $observation = Observe::find()->withDeleted()->where(['id' => $image->observe_id])->one();

        return $this->render('//science/image', [
            'image' => $image,
            'observation' => $observation,
            'solution' => PlateSolution::find()->where(['image_id' => $id])->with('hintSkyObject')->one(),
            'jobs' => Job::find()->where(['image_id' => $id])->with('skyObject')->orderBy(['id' => SORT_DESC])->all(),
            'analyses' => Analysis::find()->where(['image_id' => $id])->with('skyObject')->orderBy(['quality_score' => SORT_DESC])->all(),
            'preview' => Science::previewPaths([$id])[$id] ?? $image->path,
        ]);
    }

    public function actionLog($level = null)
    {
        $query = LogEntry::find()->orderBy(['id' => SORT_DESC]);
        $query->andFilterWhere(['level' => $level]);

        return $this->render('//science/log', [
            'dataProvider' => new ActiveDataProvider(['query' => $query, 'pagination' => ['pageSize' => 100], 'sort' => false]),
            'level' => $level,
        ]);
    }

    public function actionRerun(int $id)
    {
        if (Image::findOne($id) === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        if (Science::enqueue(Job::KIND_PLATE_SOLVE, $id, Job::REASON_MANUAL, Job::PRIORITY_MANUAL, Yii::$app->user->id)) {
            Flash::addSuccess('A kép bekerült a sorba.');
        } else {
            Flash::addWarning('A kép már a sorban van.');
        }

        return $this->redirect(['image', 'id' => $id]);
    }

    public function actionCancel(int $id)
    {
        $updated = Job::updateAll(
            ['status' => Job::STATUS_CANCELLED, 'finished_at' => new \yii\db\Expression('now()')],
            ['id' => $id, 'status' => Job::STATUS_QUEUED]
        );

        $updated ? Flash::addSuccess('A feladat törölve.') : Flash::addWarning('Csak várakozó feladat törölhető.');

        return $this->redirect(['job', 'id' => $id]);
    }

    public function actionEnqueueMissing()
    {
        $count = Science::enqueueMissing(Job::REASON_BACKFILL, Yii::$app->user->id);
        Flash::addSuccess("$count kép bekerült a sorba.");

        return $this->redirect(['index']);
    }

    public function actionRetryFailed()
    {
        $count = Science::enqueueFailed(Yii::$app->user->id);
        Flash::addSuccess("$count sikertelen kép újra a sorban.");

        return $this->redirect(['index']);
    }
}
