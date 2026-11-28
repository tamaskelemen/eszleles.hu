<?php
namespace app\models\forms;

use app\components\Flash;
use app\components\news\types\ObservationUpload;
use app\models\Activity;
use app\models\Observe;
use phpDocumentor\Reflection\Types\Parent_;
use Yii;
use yii\db\Exception;
use yii\web\UploadedFile;

class DeepSkyForm extends AbstractObserveForm
{
    public $object_type;
    public $type  = Observe::TYPE_DEEP_SKY;

    /** @var string[]|null see Observe */
    public $skyObjectItems;

    /** @var string|null see Observe */
    public $skyObjectTitle;

    /*
     * TODO:
     *  -datum helyett pontos ido kell
     *  -valahol megadni, hogy leírásban add meg a nagyítást
     *
     * -feature request:
     *  több nagyítás? több okulár miatt
     *
     */
    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return array_merge(
            parent::attributeLabels(),
            [
            'object_type' => 'Típus',
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        $rules = [
            [['object_type', '!type'], 'string', 'max' => 255],
            [['skyObjectItems'], 'each', 'rule' => ['string']],
            [['skyObjectTitle'], 'string'],
        ];
        
        return array_merge(parent::rules(), $rules);
    }

    /**
     * @return bool
     */
    public function register()
    {
        $this->image = UploadedFile::getInstance($this, 'image');

        if (!$this->validate()) {
            return false;
        }

        $observe = new Observe();

        $observe->observer_id = Yii::$app->user->id;
        $observe->object_name = $this->object_name;
        $observe->telescope = $this->telescope;
        $observe->location = $this->location;
        $observe->mechanics = $this->mechanics;
        $observe->camera = $this->camera;
        $observe->seeing = $this->seeing;
        $observe->transparency = $this->transparency;
        $observe->date = $this->date;
        $observe->description = $this->description;
        $observe->type = $this->type;
        $observe->filter = $this->filter;
        $observe->expo = $this->expo;
        $observe->skyObjectItems = $this->skyObjectItems;
        $observe->skyObjectTitle = $this->skyObjectTitle;

        $transaction = Yii::$app->db->beginTransaction();

        try {
            if (!$observe->save()) {
                throw new Exception("Az észlelés feltöltése nem sikerült.");
            }

            $this->uploadImage($observe->id);

            $this->id = $observe->id;

            $transaction->commit();
            Activity::log(Yii::$app->user->id, Activity::TYPE_OBSERVATION_CREATE, $observe->id);
            ObservationUpload::record($observe);

            return true;

        } catch (\Exception $e) {
            Flash::addDanger($e->getMessage());
            $transaction->rollBack();
            return false;
        }
    }
}
