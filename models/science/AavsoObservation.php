<?php

namespace app\models\science;

use yii\db\ActiveRecord;

/**
 * An observation of the AAVSO International Database (`science.aavso_observations`), kept once it was fetched for the
 * comparison chart of a star, see `components/discoveries/variable/Aavso`.
 *
 * @property int $id the AAVSO observation id
 * @property int $variable_star_id
 * @property double $jd
 * @property double $magnitude
 * @property double|null $uncertainty
 * @property string $band AAVSO band name (Vis., V, TG, CV, …)
 * @property bool $fainter_than an upper limit
 * @property string|null $obscode the observer code
 * @property string|null $obstype the numeric code of the API
 * @property string $fetched_at
 */
class AavsoObservation extends ActiveRecord
{
    public static function tableName()
    {
        return 'science.aavso_observations';
    }
}
