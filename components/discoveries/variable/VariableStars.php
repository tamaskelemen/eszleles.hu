<?php

namespace app\components\discoveries\variable;

use app\components\discoveries\Topic;
use app\models\science\FitsFile;
use app\models\science\FitsUpload;
use yii\db\Query;

/**
 * Változócsillagok: FITS files uploaded by the admins, plate solved by the worker, later the brightness of the known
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
        return 'FITS fájlok feltöltése: a feldolgozó plate solvingolja őket, és (hamarosan) megméri a látómezőben '
            . 'lévő ismert változócsillagok fényességét.';
    }

    public function getUrl()
    {
        return ['/variable-star/index'];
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

        return "{$row['uploads']} feltöltés, {$row['files']} fájl";
    }
}
