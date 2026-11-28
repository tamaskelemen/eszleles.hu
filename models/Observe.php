<?php

namespace app\models;

use app\components\BadgeSync;
use app\components\Helper;
use app\components\SkyLinker;
use app\components\SkyMap;
use Yii;
use yii\db\Expression;
use yii\helpers\Url;

/**
 * This is the model class for table "observations".
 *
 * @property int $id
 * @property string|null $object_name
 * @property string|null $catalog_number
 * @property string|null $constellation
 * @property string|null $object_type
 * @property string|null $telescope
 * @property string|null $camera
 * @property int|null $seeing
 * @property int|null $transparency
 * @property string|null $location
 * @property string|null $source
 * @property string|null $date
 * @property int|null $observer_id
 * @property string|null $description
 * @property string|null $uploaded_at
 * @property string|null $edited_at
 * @property string $type
 * @property string $mechanics
 * @property double $moon_phase
 * @property string $meteor_membership
 * @property double $brightness
 * @property string $color
 * @property string $expo
 * @property string $filter
 * @property string $duration
 * @property string $coverage
 * @property bool $has_no_sky_object set by an admin, there is nothing to find in the title
 *
 * @property User $observer
 * @property ObservationSkyObject[] $skyObjectLinks
 * @property string|null $deleted_at see SoftDelete
 * @property int|null $deleted_by
 */
class Observe extends \yii\db\ActiveRecord implements CommentTarget
{
    use SoftDelete;

    const TYPE_DEEP_SKY = "deepsky";
    const TYPE_MOON = "moon";
    const TYPE_PLANET = "planet";
    const TYPE_METEOR = "meteor";
    const TYPE_LANDSCAPE = "landscape";
    const TYPE_COMET = "comet";
    const TYPE_SUN = "sun";
    const TYPE_ECLIPSE = "eclipse";

    const PREVIOUS_VALUE_ATTRIBUTES = ['telescope', 'camera', 'mechanics', 'location'];
    const PREVIOUS_VALUE_LIMIT = 20;

    /** @var string[]|null sky objects chosen by the uploader, see SkyObjectInput */
    public $skyObjectItems;

    /** @var string|null the title the sky objects were chosen for, null if they were not chosen */
    public $skyObjectTitle;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'observations';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['object_name', 'telescope', 'location', 'description', 'date'], 'required', 'message' => "A mezőt kötelező kitölteni!"],
            // attributes marked with ! are set by the application only, they can not be loaded from a request
            [['seeing', 'transparency', '!observer_id'], 'default', 'value' => null],
            [['seeing', 'transparency', '!observer_id'], 'integer'],
            [['seeing'], 'in', 'range' => range(1, 10)],
            [['transparency'], 'in', 'range' => range(1, 5)],
            [['date'], 'date', 'format' => 'yyyy-MM-dd'],
            [['description', '!type', 'mechanics', 'color', 'filter', 'expo'], 'string'],
            [['object_name', 'catalog_number', 'constellation', 'object_type', 'telescope', 'camera', 'location', 'meteor_membership'], 'string', 'max' => 255],
            [['!observer_id'], 'exist', 'skipOnError' => true, 'targetClass' => User::class, 'targetAttribute' => ['observer_id' => 'id']],
            [['brightness'], 'double'],
            [['moon_phase', 'coverage', 'duration'], 'string', 'max' => 255],
            [['skyObjectItems'], 'each', 'rule' => ['string']],
            [['skyObjectTitle'], 'string'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'object_name' => 'Objektum neve',
            'catalog_number' => 'Katalógus szám',
            'constellation' => 'Csillagkép',
            'object_type' => 'Objektum típus',
            'type' => 'Típus',
            'telescope' => 'Távcső',
            'camera' => 'Kamera',
            'mechanics' => 'Mechanika',
            'moon_phase' => 'Hold fázis',
            'duration' => 'Időtartam',
            'coverage' => 'Fedettség',
            'seeing' => 'Nyugodtság',
            'transparency' => 'Átlátszóság',
            'location' => 'Helyszín',
            'date' => 'Időpont',
            'observer_id' => 'Feltöltő',
            'description' => 'Leírás',
            'uploaded_at' => 'Feltöltve',
            'edited_at' => 'Szerkesztve',
            'meteor_membership' => 'Rajtagság',
            'brightness' => 'Fényesség',
            'color' => 'Szín',
            'expo' => 'Expozíciós adatok',
            'filter' => 'Szűrők',
        ];
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getObserver()
    {
        return $this->hasOne(User::class, ['id' => 'observer_id']);
    }

    public function getComments()
    {
        return $this->hasMany(Comment::class, ['observation_id' => 'id']);
    }
//    /**
//     * @return Comment[]|array
//     */
//    public function getComments()
//    {
//        return Comment::find()->where(['observation_id' => $this->id])->orderBy(['created_at' => SORT_DESC])->all();
//    }

    /**
     * @param bool $insert
     * @return bool
     */
    public function beforeSave($insert)
    {
        if ($this->isNewRecord) {
            $this->uploaded_at = new Expression("NOW()");
        }

        $this->edited_at = new Expression("NOW()");

        return parent::beforeSave($insert);
    }

    /**
     * {@inheritdoc}
     */
    public function afterSave($insert, $changedAttributes)
    {
        parent::afterSave($insert, $changedAttributes);

        if ($insert || array_intersect_key($changedAttributes, ['type' => null, 'observer_id' => null])) {
            BadgeSync::markChanged($this->observer_id);
            BadgeSync::markChanged($changedAttributes['observer_id'] ?? null);
        }

        if ($this->type !== self::TYPE_DEEP_SKY) {
            return;
        }

        // the title counts too, the map lists the catalogs of the not identified ones
        SkyMap::clearCache();

        $isTitleChanged = $insert || array_key_exists('object_name', $changedAttributes);

        if ($isTitleChanged) {
            $this->setHasNoSkyObject(false);
        }

        if ($this->skyObjectTitle === null) {
            if ($isTitleChanged || array_key_exists('constellation', $changedAttributes)) {
                (new SkyLinker())->rematch($this);
            }

            return;
        }

        $linker = new SkyLinker();
        $isComplete = trim($this->skyObjectTitle) === trim($this->object_name);
        $linker->confirm($this, (array)$this->skyObjectItems, $isComplete);

        // the form was sent before the objects of the new title could have been shown
        if (!$isComplete) {
            $linker->rematch($this);
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function afterSoftDelete($at, $by)
    {
        // the comments go with it; the images and the identifications are kept for a restore, the queries that join
        // the identifications leave the deleted observations out
        Comment::deleteOfTarget('observation_id', $this->id, $at, $by);
    }

    /**
     * {@inheritdoc}
     */
    public function afterDelete()
    {
        parent::afterDelete();

        SkyMap::clearCache();
        BadgeSync::markChanged($this->observer_id);
        Activity::log($this->deleted_by ?? $this->observer_id, Activity::TYPE_OBSERVATION_DELETE, $this->id, [
            'target_user_id' => $this->observer_id,
        ]);
    }

    /**
     * Saves the mark without touching anything else (e.g. the time of the last edit).
     *
     * @param bool $value
     */
    public function setHasNoSkyObject($value)
    {
        if ((bool)$this->has_no_sky_object !== $value) {
            $this->updateAttributes(['has_no_sky_object' => $value]);
            SkyMap::clearCache();
        }
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getSkyObjectLinks()
    {
        return $this->hasMany(ObservationSkyObject::class, ['observation_id' => 'id'])
            ->with('skyObject')
            ->orderBy(['observation_sky_objects.id' => SORT_ASC]);
    }

    /**
     * Objects to show to the visitors.
     * @return ObservationSkyObject[]
     */
    public function getVisibleSkyObjectLinks()
    {
        return array_filter($this->skyObjectLinks, function (ObservationSkyObject $link) {
            return $link->isVisible();
        });
    }

    public static function getVisibleAttributes()
    {
        return [
            'telescope',
            'date',
            'location',
            'transparency',
            'seeing',
            'camera',
            'mechanics',
            'expo',
            'filter',
        ];
    }

    public static function getAllTypes()
    {
        return [
            self::TYPE_MOON => 'Hold',
            self::TYPE_DEEP_SKY => 'Mélyég',
            self::TYPE_PLANET => 'Bolygó',
            self::TYPE_METEOR => 'Meteor',
            self::TYPE_LANDSCAPE => 'Asztrotájkép',
            self::TYPE_COMET => 'Üstökös',
            self::TYPE_SUN => 'Nap',
            self::TYPE_ECLIPSE => 'Fogyatkozás',
        ];
    }

    public static function getAllHelptext()
    {
        return [
            'telescope' => 'Objektív vagy távcső',
            'date' => 'Az észlelés dátuma',
            'location' => 'Helyszín, ahol a megfigyelés történt',
            'transparency' => 'A légkör átlátszósága egy 1-5 skálán',
            'seeing' => 'A légkör nyugodtsága egy 1-10 skálán',
            'mechanics' => 'A mechanika amit használtál a távcsöved alatt',
            'filter' => 'Mély-ég vagy egyéb szűrők',
            'expo' => 'ISO érték, rekeszérték, záridő, hány darab kép',
            'camera' => 'Kamera vagy szenzor, amivel a kép készült',
        ];
    }

    public static function getAttribteHelpText($attribute) {
        return self::getAllHelptext()[$attribute] ?? "";
    }

    /**
     * Values the user has used in their earlier observations (of any type), latest first.
     * Values that differ only in letter case or surrounding spaces are listed once.
     *
     * @param int $userId
     * @return array lists of values indexed by attribute
     */
    public static function getPreviousValues($userId)
    {
        $observations = self::find()
            ->select(self::PREVIOUS_VALUE_ATTRIBUTES)
            ->ofUser($userId)
            ->orderBy(['id' => SORT_DESC])
            ->asArray()
            ->all();

        $previousValues = [];

        foreach (self::PREVIOUS_VALUE_ATTRIBUTES as $attribute) {
            $values = [];

            foreach ($observations as $observation) {
                $value = trim((string)$observation[$attribute]);

                if ($value !== '') {
                    $values += [mb_strtolower($value) => $value];
                }
            }

            $previousValues[$attribute] = array_slice(array_values($values), 0, self::PREVIOUS_VALUE_LIMIT);
        }

        return $previousValues;
    }

    /**
     * @param string $name
     */
    public static function getTypeName(string $name)
    {
        return self::getAllTypes()[$name];
    }
    /**
     * The original image of the latest image version (the main image).
     * @return \yii\db\ActiveQuery
    */
    public function getImage()
    {
        return $this->hasOne(Image::class, ['observe_id' => 'id'])->where(['size'=> Image::SIZE_ORIGINAL])->orderBy(['id' => SORT_DESC]);
    }

    /**
     * The thumbnail of the latest image version.
     * @return \yii\db\ActiveQuery
     */
    public function getThumbnail()
    {
        return $this->hasOne(Image::class, ['observe_id' => 'id'])->where(['size'=> Image::SIZE_THUMBNAIL])->orderBy(['id' => SORT_DESC]);
    }

    /**
     * The medium size of the latest image version, see Image::SIZE_MEDIUM. It can be missing for an old image until
     * `php yii images/medium` makes it.
     * @return \yii\db\ActiveQuery
     */
    public function getMedium()
    {
        return $this->hasOne(Image::class, ['observe_id' => 'id'])->where(['size'=> Image::SIZE_MEDIUM])->orderBy(['id' => SORT_DESC]);
    }

    /**
     * All image versions, latest first.
     * @return \yii\db\ActiveQuery
     */
    public function getImageVersions()
    {
        return $this->hasMany(ImageVersion::class, ['observe_id' => 'id'])->orderBy(['id' => SORT_DESC]);
    }

    /**
     * Image versions uploaded before the current main image, latest first.
     * @return ImageVersion[]
     */
    public function getPreviousImageVersions()
    {
        return array_slice($this->getImageVersions()->with('image', 'thumbnail')->all(), 1);
    }

    /**
     * @return string
     */
    public function getImagePath()
    {
        if ($this->image != null) {
            return $this->image->path;
        }

        return "/pictures/noimage.png";
    }

    /**
     * @return string
     */
    public function getThumbnailPath()
    {
        if ($this->thumbnail != null ) {
            return $this->thumbnail->path;
        }

        return "/pictures/noimage.png";
    }

    /**
     * @return string
     */
    public function getViewUrl()
    {
        return Url::to(["/" . $this->type . "/view", "id" => $this->id]);
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentUrl()
    {
        return $this->getViewUrl();
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentOwnerId()
    {
        return $this->observer_id;
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentTitle()
    {
        return (string)$this->object_name;
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentPicture()
    {
        return $this->getThumbnailPath();
    }

    /**
     * {@inheritdoc}
     */
    public function getCommentNotificationText()
    {
        return 'hozzászólt az észlelésedhez:';
    }

    public function generateUrl()
    {
        $url = "";
        $url .= Yii::$app->getHomeUrl();
        $url .= "/";
        $type = self::getTypeName($this->type);
        $url .= lcfirst(Helper::replaceUnaccent($type));
        $url .= "/";
        $url .= $this->id;
        $url .= "-";
        $title = Helper::replaceUnaccent($this->object_name);
        $title = urlencode($title);
        $url .=  str_replace(' ', '_', $title);

        return $url;
    }

    /**
     * @return bool
     */
    public function isNew()
    {
        if (strtotime($this->uploaded_at) >= strtotime('-24 hours')) {
            return true;
        }

        return false;
    }

    /**
     * {@inheritdoc}
     * @return ObservesQuery the active query used by this AR class.
     */
    public static function find()
    {
        return new ObservesQuery(get_called_class());
    }
}
