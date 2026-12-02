<?php

namespace app\models\science;

use app\models\SkyObject;
use app\models\User;
use yii\db\ActiveRecord;

/**
 * One upload of Műhely / Változócsillagok (`science.fits_uploads`): several FITS files of an admin, see
 * README-valtozocsillagok.md.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $note
 * @property string|null $target what the uploader measured, a hint for the plate solving (deep sky object or VSX name)
 * @property double|null $target_ra found by the site (deep sky object) or by the worker (VSX)
 * @property double|null $target_dec
 * @property int|null $target_sky_object_id
 * @property string $created_at
 *
 * @property User|null $user
 * @property FitsFile[] $files
 */
class FitsUpload extends ActiveRecord
{
    public static function tableName()
    {
        return 'science.fits_uploads';
    }

    public function rules()
    {
        return [
            [['note'], 'string', 'max' => 2000],
            [['target'], 'string', 'max' => 64],
            [['note', 'target'], 'trim'],
            [['note', 'target'], 'default', 'value' => null],
        ];
    }

    public function attributeLabels()
    {
        return [
            'note' => 'Megjegyzés',
            'target' => 'Célcsillag',
        ];
    }

    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

    public function getFiles()
    {
        return $this->hasMany(FitsFile::class, ['upload_id' => 'id'])->orderBy(['id' => SORT_ASC]);
    }

    public function getTargetSkyObject()
    {
        return $this->hasOne(SkyObject::class, ['id' => 'target_sky_object_id']);
    }
}
