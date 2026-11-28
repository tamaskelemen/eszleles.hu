<?php

namespace app\models;

use Yii;

/**
 * The observations, comments and posts are never deleted from the database, only marked deleted (`deleted_at`,
 * `deleted_by`), so they can be restored. delete() and deleteAll() do that instead of a DELETE, and the queries of
 * the model (SoftDeleteQuery) leave the deleted rows out.
 *
 * What goes with a deleted row (e.g. the comments of a post) is marked with the same `deleted_at`, see
 * afterSoftDelete(), so a restore can find it.
 *
 * Used by ActiveRecords with the columns `deleted_at` and `deleted_by` whose find() returns a SoftDeleteQuery.
 *
 * @property string|null $deleted_at
 * @property int|null $deleted_by
 */
trait SoftDelete
{
    /**
     * @return bool
     */
    public function isDeleted()
    {
        return $this->deleted_at !== null;
    }

    /**
     * Marks the row deleted, with what goes with it (afterSoftDelete()), in one transaction. Nothing is removed.
     *
     * @return int|false 1, or false if beforeDelete() stopped it
     * @throws \Throwable
     */
    public function delete()
    {
        if ($this->isDeleted()) {
            return 1;
        }
        if (!$this->beforeDelete()) {
            return false;
        }

        $at = date('Y-m-d H:i:s');
        $by = self::deletingUserId();

        $db = static::getDb();
        $transaction = $db->getTransaction() === null ? $db->beginTransaction() : null;
        try {
            $this->updateAttributes(['deleted_at' => $at, 'deleted_by' => $by]);
            $this->afterSoftDelete($at, $by);
            if ($transaction !== null) {
                $transaction->commit();
            }
        } catch (\Throwable $e) {
            if ($transaction !== null) {
                $transaction->rollBack();
            }
            throw $e;
        }

        $this->afterDelete();

        return 1;
    }

    /**
     * Marks the matching rows deleted, nothing is removed. It does not mark what goes with them (afterSoftDelete()),
     * use delete() on each for that.
     *
     * {@inheritdoc}
     */
    public static function deleteAll($condition = null, $params = [])
    {
        return static::updateAll(
            ['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => self::deletingUserId()],
            ['and', ['deleted_at' => null], $condition ?? []],
            $params
        );
    }

    /**
     * Marks what goes with the row deleted too, with the same time. Called in the transaction of delete().
     *
     * @param string $at
     * @param int|null $by
     */
    protected function afterSoftDelete($at, $by)
    {
    }

    /**
     * @return int|null the logged in user, null in the console
     */
    protected static function deletingUserId()
    {
        return Yii::$app->has('user') && !Yii::$app->user->isGuest ? (int)Yii::$app->user->id : null;
    }
}
