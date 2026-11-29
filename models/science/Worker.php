<?php

namespace app\models\science;

use yii\db\ActiveRecord;

/**
 * The heartbeat of a running Python worker (`science.workers`), see README-tudomany.md. The worker updates it at
 * least every HEARTBEAT seconds, also while it is busy.
 *
 * @property string $name
 * @property string|null $version git commit of the code it runs
 * @property string|null $host
 * @property string $state idle / busy / stopped
 * @property int|null $job_id
 * @property string $started_at
 * @property string $last_seen_at
 */
class Worker extends ActiveRecord
{
    /** seconds between two heartbeats, as in science/worker/config.py */
    const HEARTBEAT = 30;

    public static function tableName()
    {
        return 'science.workers';
    }

    public function isAlive(): bool
    {
        return $this->state !== 'stopped' && time() - strtotime($this->last_seen_at) < 3 * self::HEARTBEAT;
    }

    public function getStateLabel(): string
    {
        if (!$this->isAlive()) {
            return $this->state === 'stopped' ? 'Leállt' : 'Nem válaszol';
        }

        return $this->state === 'busy' ? 'Dolgozik' : 'Vár';
    }

    public function getStateClass(): string
    {
        if (!$this->isAlive()) {
            return $this->state === 'stopped' ? 'secondary' : 'danger';
        }

        return $this->state === 'busy' ? 'primary' : 'success';
    }
}
