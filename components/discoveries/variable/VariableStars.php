<?php

namespace app\components\discoveries\variable;

use app\components\discoveries\Topic;
use app\models\science\FitsFile;
use app\models\science\FitsUpload;
use app\models\science\VariableMeasurement;
use yii\db\Query;

/**
 * Változócsillagok: FITS files uploaded by the admins, plate solved by the worker, and the brightness of the known
 * variable stars in their fields. See README-valtozocsillagok.md.
 */
class VariableStars extends Topic
{
    public function getTitle(): string
    {
        return 'Változócsillagok';
    }

    public function getDescription(): string
    {
        return 'FITS fájlok feltöltése: a feldolgozó plate solvingolja őket, és megméri a látómezőben lévő ismert '
            . 'változócsillagok fényességét Gaia összehasonlító csillagokhoz képest.';
    }

    public function getUrl()
    {
        return ['/variable-star/index'];
    }

    public function getImage(): ?string
    {
        // a ZTF g light curve with our estimates under it
        return '/pictures/discoveries/variable-stars.jpg';
    }

    public function getIcon(): string
    {
        return 'fa-star-half-o';
    }

    public function getSummary(): ?string
    {
        $row = (new Query())
            ->select(['uploads' => 'count(DISTINCT u.id)', 'files' => 'count(f.id)'])
            ->from(['u' => FitsUpload::tableName()])
            ->leftJoin(['f' => FitsFile::tableName()], 'f.upload_id = u.id')
            ->one();

        $measured = (new Query())
            ->from(VariableMeasurement::tableName())
            ->where(['upper_limit' => false])
            ->andWhere(['not', ['magnitude' => null]])
            ->count('DISTINCT variable_star_id');

        return "{$row['uploads']} feltöltés, {$row['files']} fájl, $measured mért csillag";
    }
}
