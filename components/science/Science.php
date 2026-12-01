<?php

namespace app\components\science;

use app\components\Features;
use app\models\Image;
use app\models\Observe;
use app\models\science\Analysis;
use app\models\science\Job;
use app\models\User;
use Yii;
use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

/**
 * The PHP side of the citizen science pipeline, see README-tudomany.md: it puts the jobs in the queue
 * (`science.jobs`), the Python worker in `science/` does them and writes the results into the `science` schema.
 */
class Science
{
    /** the database role of the worker, see grant() */
    const WORKER_ROLE = 'science_worker';

    /** the observation types whose images are processed */
    const TYPES = [Observe::TYPE_DEEP_SKY];

    /** the tables of the app the worker reads */
    const READ_TABLES = ['images', 'observations', 'observation_sky_objects', 'sky_objects'];

    /**
     * Queues the plate solving of a just uploaded original image, if its observation is of a processed type. It runs
     * in the upload's transaction, so the job only exists (and the worker only wakes up) if the upload is saved.
     * A failure here must not stop the upload: it is logged and the image can be queued later from the admin.
     */
    public static function onImageUploaded(Image $image)
    {
        if (!Features::isEnabled(Features::SCIENCE)) {
            return;
        }

        $db = Yii::$app->db;
        // a savepoint, so a failed insert (e.g. before the migration) does not break the upload's transaction
        $transaction = $db->beginTransaction();

        try {
            $type = Observe::find()->select('type')->where(['id' => $image->observe_id])->scalar();

            if (in_array($type, self::TYPES, true)) {
                self::enqueue(Job::KIND_PLATE_SOLVE, $image->id, Job::REASON_UPLOAD, Job::PRIORITY_UPLOAD);
            }

            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollBack();
            Yii::error($e, __METHOD__);
        }
    }

    /**
     * Queues a job, unless the same one is waiting or running already.
     * @return bool whether a new job was queued
     */
    public static function enqueue(string $kind, int $imageId, string $reason, int $priority = Job::PRIORITY_UPLOAD, ?int $userId = null, ?int $skyObjectId = null): bool
    {
        $pending = Job::find()
            ->where(['kind' => $kind, 'image_id' => $imageId, 'sky_object_id' => $skyObjectId,
                'status' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING]])
            ->exists();

        if ($pending) {
            return false;
        }

        $job = new Job([
            'kind' => $kind,
            'image_id' => $imageId,
            'sky_object_id' => $skyObjectId,
            'reason' => $reason,
            'priority' => $priority,
            'requested_by' => $userId,
        ]);

        if (!$job->save()) {
            throw new \RuntimeException('A feladat mentése nem sikerült: ' . json_encode($job->getErrors()));
        }

        return true;
    }

    /**
     * The original images of the latest versions of the processed observations, the ones the pipeline is about.
     */
    public static function imagesQuery(): Query
    {
        return (new Query())
            ->select('i.id')
            ->from(['i' => Image::tableName()])
            ->innerJoin(['o' => Observe::tableName()], 'o.id = i.observe_id AND o.deleted_at IS NULL')
            ->where(['i.size' => Image::SIZE_ORIGINAL, 'o.type' => self::TYPES]);
    }

    /**
     * Queues the plate solving of the images that have no result yet and are not queued either.
     * @return int the number of new jobs
     */
    public static function enqueueMissing(string $reason = Job::REASON_BACKFILL, ?int $userId = null): int
    {
        $query = self::imagesQuery()
            ->leftJoin(['ps' => 'science.plate_solutions'], 'ps.image_id = i.id')
            ->andWhere(['ps.image_id' => null])
            ->andWhere(['not exists', (new Query())
                ->from(['j' => Job::tableName()])
                ->where('j.image_id = i.id')
                ->andWhere(['j.kind' => Job::KIND_PLATE_SOLVE, 'j.status' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING]])])
            ->orderBy(['i.id' => SORT_DESC]);

        return self::insertJobs($query->column(), $reason, Job::PRIORITY_BACKFILL, $userId);
    }

    /**
     * Queues the plate solving again of the images whose last result is a failure.
     * @return int the number of new jobs
     */
    public static function enqueueFailed(?int $userId = null): int
    {
        $query = self::imagesQuery()
            ->innerJoin(['ps' => 'science.plate_solutions'], 'ps.image_id = i.id')
            ->andWhere(['ps.status' => 'failed'])
            ->andWhere(['not exists', (new Query())
                ->from(['j' => Job::tableName()])
                ->where('j.image_id = i.id')
                ->andWhere(['j.kind' => Job::KIND_PLATE_SOLVE, 'j.status' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING]])]);

        return self::insertJobs($query->column(), Job::REASON_RETRY, Job::PRIORITY_BACKFILL, $userId);
    }

    /**
     * Queues the galaxy measurements of the solved images (`science.galaxy_targets()`, the same rule as the worker's
     * after a plate solving) that have no result yet, or all of them. Waiting or running ones are left out.
     * @param bool $all also the ones measured already (e.g. after a new version of the measuring)
     * @return int the number of new jobs
     */
    public static function enqueueGalaxies(bool $all = false, string $reason = Job::REASON_BACKFILL, ?int $userId = null, ?int $skyObjectId = null): int
    {
        $images = self::imagesQuery()
            ->innerJoin(['ps' => 'science.plate_solutions'], "ps.image_id = i.id AND ps.status = 'solved'");

        $query = (new Query())
            ->select(['image_id' => 'i.id', 't.sky_object_id'])
            ->from(['i' => $images])
            ->innerJoin(['t' => new Expression('LATERAL science.galaxy_targets(i.id)')], 'true')
            ->where(['not exists', (new Query())
                ->from(['j' => Job::tableName()])
                ->where('j.image_id = i.id AND j.sky_object_id = t.sky_object_id')
                ->andWhere(['j.kind' => Job::KIND_GALAXY_MORPHOLOGY, 'j.status' => [Job::STATUS_QUEUED, Job::STATUS_RUNNING]])])
            ->andFilterWhere(['t.sky_object_id' => $skyObjectId])
            ->orderBy(['i.id' => SORT_DESC]);

        if (!$all) {
            $query->andWhere(['not exists', (new Query())
                ->from(['a' => Analysis::tableName()])
                ->where('a.image_id = i.id AND a.sky_object_id = t.sky_object_id')
                ->andWhere(['a.module' => Analysis::MODULE_GALAXY_MORPHOLOGY])]);
        }

        $rows = array_map(function ($row) use ($reason, $userId) {
            return [Job::KIND_GALAXY_MORPHOLOGY, (int)$row['image_id'], (int)$row['sky_object_id'], $reason,
                Job::PRIORITY_BACKFILL, $userId];
        }, $query->all());

        foreach (array_chunk($rows, 500) as $chunk) {
            Yii::$app->db->createCommand()
                ->batchInsert(Job::tableName(), ['kind', 'image_id', 'sky_object_id', 'reason', 'priority', 'requested_by'], $chunk)
                ->execute();
        }

        return count($rows);
    }

    /**
     * Small versions of the original images for the lists: the thumbnail of the same image version, or the original.
     * @param int[] $imageIds
     * @return string[] path by image id
     */
    public static function previewPaths(array $imageIds): array
    {
        $imageIds = array_values(array_unique(array_filter($imageIds)));
        if (!$imageIds) {
            return [];
        }

        $rows = (new Query())
            ->select(['i.id', 'path' => 'coalesce(t.path, i.path)'])
            ->from(['i' => Image::tableName()])
            ->leftJoin(['t' => Image::tableName()],
                't.image_version_id = i.image_version_id AND t.size = :thumbnail', [':thumbnail' => Image::SIZE_THUMBNAIL])
            ->where(['i.id' => $imageIds])
            ->all();

        $paths = [];
        foreach ($rows as $row) {
            $paths[$row['id']] = $row['path'];
        }

        return $paths;
    }

    /**
     * The observations of the images, also the deleted ones (marked by `deleted_at`).
     * @param int[] $imageIds
     * @return array[] rows (id, object_name, observer, deleted_at) by image id
     */
    public static function observationsOfImages(array $imageIds): array
    {
        $imageIds = array_values(array_unique(array_filter($imageIds)));
        if (!$imageIds) {
            return [];
        }

        return (new Query())
            ->select(['image_id' => 'i.id', 'o.id', 'o.object_name', 'o.type', 'o.deleted_at', 'o.observer_id',
                // as everywhere, a deactivated account shows no name
                'observer' => new Expression('CASE WHEN u.deactivated_at IS NULL THEN u.name ELSE :deactivated END',
                    [':deactivated' => User::DEACTIVATED_NAME])])
            ->from(['i' => Image::tableName()])
            ->innerJoin(['o' => Observe::tableName()], 'o.id = i.observe_id')
            ->leftJoin(['u' => 'users'], 'u.id = o.observer_id')
            ->where(['i.id' => $imageIds])
            ->indexBy('image_id')
            ->all();
    }

    private static function insertJobs(array $imageIds, string $reason, int $priority, ?int $userId): int
    {
        if (!$imageIds) {
            return 0;
        }

        $rows = array_map(function ($id) use ($reason, $priority, $userId) {
            return [Job::KIND_PLATE_SOLVE, (int)$id, $reason, $priority, $userId];
        }, $imageIds);

        foreach (array_chunk($rows, 500) as $chunk) {
            Yii::$app->db->createCommand()
                ->batchInsert(Job::tableName(), ['kind', 'image_id', 'reason', 'priority', 'requested_by'], $chunk)
                ->execute();
        }

        return count($rows);
    }

    /**
     * Gives the worker's role what it needs: reading the app tables it uses, everything in the `science` schema.
     * Run by the migration and by `php yii science/grant` (e.g. after creating the role).
     *
     * @param callable $say gets the messages
     * @return bool whether the role exists
     */
    public static function grant(Connection $db, callable $say): bool
    {
        $role = self::WORKER_ROLE;
        $exists = (new Query())->from('pg_roles')->where(['rolname' => $role])->exists($db);

        if (!$exists) {
            $say("The role $role does not exist yet, create it and run `php yii science/grant`, see README-tudomany.md.");
            return false;
        }

        $tables = implode(', ', self::READ_TABLES);
        $db->createCommand("GRANT USAGE ON SCHEMA public TO $role")->execute();
        $db->createCommand("GRANT SELECT ON $tables TO $role")->execute();
        $db->createCommand("GRANT USAGE ON SCHEMA science TO $role")->execute();
        $db->createCommand("GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA science TO $role")->execute();
        $db->createCommand("GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA science TO $role")->execute();
        // the tables of the later migrations, made by the same (app) user
        $db->createCommand("ALTER DEFAULT PRIVILEGES IN SCHEMA science GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO $role")->execute();
        $db->createCommand("ALTER DEFAULT PRIVILEGES IN SCHEMA science GRANT USAGE, SELECT ON SEQUENCES TO $role")->execute();

        $say("Granted the rights of $role.");
        return true;
    }
}
