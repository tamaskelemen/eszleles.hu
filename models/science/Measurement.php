<?php

namespace app\models\science;

use yii\db\ActiveRecord;

/**
 * One measured number of an analysis (`science.measurements`): what it is comes from its key, see
 * `components/discoveries/galaxy/Measures`.
 *
 * @property int $analysis_id
 * @property string $key
 * @property double|null $value
 * @property double|null $error 1σ, in the unit of the value
 */
class Measurement extends ActiveRecord
{
    public static function tableName()
    {
        return 'science.measurements';
    }
}
