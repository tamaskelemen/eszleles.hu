<?php

namespace app\models;

/**
 * @see RadioStation
 */
class RadioStationsQuery extends \yii\db\ActiveQuery
{
    use SoftDeleteQuery;

    /**
     * @param int $id
     * @return $this
     */
    public function ofId(int $id)
    {
        return $this->andWhere(['radio_stations.id' => $id]);
    }

    /**
     * @return $this by name
     */
    public function byName()
    {
        return $this->orderBy(['radio_stations.name' => SORT_ASC]);
    }
}
