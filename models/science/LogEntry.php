<?php

namespace app\models\science;

use yii\db\ActiveRecord;

/**
 * What a worker says outside the jobs (`science.log`): starting, stopping, losing the database, crashes. The output
 * of a job is in Job::$log.
 *
 * @property int $id
 * @property string $created_at
 * @property string|null $worker
 * @property string $level info / warning / error
 * @property string $message
 * @property int|null $job_id
 */
class LogEntry extends ActiveRecord
{
    const LEVEL_CLASSES = [
        'info' => 'secondary',
        'warning' => 'warning',
        'error' => 'danger',
    ];

    public static function tableName()
    {
        return 'science.log';
    }
}
