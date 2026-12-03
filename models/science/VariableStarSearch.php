<?php

namespace app\models\science;

use app\components\discoveries\variable\VariableTypes;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\Expression;
use yii\db\Query;

/**
 * The filters of the star list of Műhely / Változócsillagok (`/muhely/valtozocsillagok`): every star met in a FITS
 * file, with the aggregates of its measurements (VariableStar's list properties). GET params are Hungarian: nev,
 * kategoria, sav, allapot, rendezes (and oldal for the page).
 */
class VariableStarSearch extends Model
{
    const PAGE_SIZE = 25;

    const STATUS_MEASURED = 'mert';
    const STATUS_LIMITS = 'hatar';
    const STATUS_ALL = 'mind';

    const SORT_MEASUREMENTS = 'meresek';
    const SORT_LAST = 'utolso';
    const SORT_NAME = 'nev';
    const SORT_AMPLITUDE = 'amplitudo';
    const SORT_BRIGHTNESS = 'fenyesseg';

    /** @var string|null part of the name, spaces and case ignored */
    public $nev;
    /** @var string|null main category of the VSX type (VariableTypes) */
    public $kategoria;
    /** @var string|null band with a measured value */
    public $sav;
    /** @var string */
    public $allapot = self::STATUS_MEASURED;
    /** @var string */
    public $rendezes = self::SORT_MEASUREMENTS;

    public function formName()
    {
        return '';
    }

    public function rules()
    {
        return [
            [['nev', 'kategoria', 'sav'], 'trim'],
            [['nev', 'sav'], 'string', 'max' => 64],
            [['nev', 'kategoria', 'sav'], 'default', 'value' => null],
            ['kategoria', 'in', 'range' => array_keys(VariableTypes::CATEGORIES)],
            ['allapot', 'in', 'range' => array_keys(self::getStatusLabels())],
            ['rendezes', 'in', 'range' => array_keys(self::getSortLabels())],
        ];
    }

    public static function getStatusLabels(): array
    {
        return [
            self::STATUS_MEASURED => 'Van mért értéke',
            self::STATUS_LIMITS => 'Csak felső határ',
            self::STATUS_ALL => 'Mind',
        ];
    }

    public static function getSortLabels(): array
    {
        return [
            self::SORT_MEASUREMENTS => 'Legtöbb mérés',
            self::SORT_LAST => 'Legutóbb mért',
            self::SORT_AMPLITUDE => 'Legnagyobb mért változás',
            self::SORT_BRIGHTNESS => 'Legfényesebb',
            self::SORT_NAME => 'Név',
        ];
    }

    /** the VSX types of the stars met (null and '' too) */
    public static function getTypes(): array
    {
        return (new Query())
            ->select('var_type')
            ->distinct()
            ->from(['s' => VariableStar::tableName()])
            ->where(['exists', (new Query())->from(['m' => VariableMeasurement::tableName()])->where('m.variable_star_id = s.id')])
            ->column();
    }

    /** the categories of the stars met, for the filter: key => label, in the order of VariableTypes */
    public static function getCategoryOptions(): array
    {
        $present = array_flip(array_map([VariableTypes::class, 'categoryOf'], self::getTypes()));
        return array_intersect_key(VariableTypes::getLabels(), $present);
    }

    /** the bands with a measured value */
    public static function getBandOptions(): array
    {
        return (new Query())
            ->select('band')
            ->distinct()
            ->from(VariableMeasurement::tableName())
            ->where(['upper_limit' => false])
            ->andWhere(['not', ['magnitude' => null]])
            ->orderBy(['band' => SORT_ASC])
            ->column();
    }

    /** a filter other than the order is set */
    public function isFiltered(): bool
    {
        return $this->nev !== null || $this->kategoria !== null || $this->sav !== null
            || $this->allapot !== self::STATUS_MEASURED;
    }

    public function search(array $params): ActiveDataProvider
    {
        $this->load($params);
        if (!$this->validate()) {
            // a hand-edited URL: drop the wrong values
            foreach (array_keys($this->getErrors()) as $attribute) {
                $this->$attribute = (new self())->$attribute;
            }
            $this->clearErrors();
        }

        $value = 'NOT m.upper_limit AND m.magnitude IS NOT NULL';
        $aggregates = (new Query())
            ->select([
                'variable_star_id',
                'n_measurements' => 'count(*)',
                'n_values' => "count(*) FILTER (WHERE $value)",
                'n_limits' => 'count(*) FILTER (WHERE m.upper_limit AND m.magnitude IS NOT NULL)',
                'n_nights' => "count(DISTINCT floor(m.jd - 0.5)) FILTER (WHERE $value)",
                'n_uploads' => 'count(DISTINCT f.upload_id)',
                'first_jd' => 'min(m.jd)',
                'last_jd' => 'max(m.jd)',
                'measured_min' => "min(m.magnitude) FILTER (WHERE $value)",
                'measured_max' => "max(m.magnitude) FILTER (WHERE $value)",
                'bands' => "string_agg(DISTINCT m.band, ', ' ORDER BY m.band) FILTER (WHERE $value)",
                'last_value_id' => "(array_agg(m.id ORDER BY m.jd DESC NULLS LAST, m.id DESC) FILTER (WHERE $value))[1]",
            ])
            ->from(['m' => VariableMeasurement::tableName()])
            ->innerJoin(['f' => FitsFile::tableName()], 'f.id = m.fits_file_id')
            ->groupBy('m.variable_star_id');
        if ($this->sav !== null) {
            $aggregates->having(new Expression("bool_or($value AND m.band = :band)", [':band' => $this->sav]));
        }

        $query = VariableStar::find()
            ->alias('s')
            ->select(['s.*', 'a.*'])
            ->innerJoin(['a' => $aggregates], 'a.variable_star_id = s.id');

        if ($this->nev !== null) {
            $needle = str_replace(' ', '', mb_strtolower($this->nev));
            $query->andWhere(['like', new Expression("replace(lower(s.name), ' ', '')"), $needle]);
        }
        if ($this->kategoria !== null) {
            $types = VariableTypes::filter(self::getTypes(), $this->kategoria);
            $named = array_values(array_filter($types, 'is_string'));
            // IN never matches a null type
            $query->andWhere(count($named) < count($types)
                ? ['or', ['s.var_type' => $named], ['s.var_type' => null]]
                : ['s.var_type' => $named ?: [null]]);
        }
        if ($this->allapot === self::STATUS_MEASURED) {
            $query->andWhere(['>', 'a.n_values', 0]);
        } elseif ($this->allapot === self::STATUS_LIMITS) {
            $query->andWhere(['a.n_values' => 0])->andWhere(['>', 'a.n_limits', 0]);
        }

        $orders = [
            self::SORT_MEASUREMENTS => ['a.n_values' => SORT_DESC, 'a.n_measurements' => SORT_DESC],
            self::SORT_LAST => [new Expression('a.last_jd DESC NULLS LAST')],
            self::SORT_AMPLITUDE => [new Expression('(a.measured_max - a.measured_min) DESC NULLS LAST')],
            self::SORT_BRIGHTNESS => [new Expression('a.measured_min ASC NULLS LAST')],
            self::SORT_NAME => [],
        ];
        $order = $orders[$this->rendezes];
        $order[] = new Expression('s.name ASC, s.id ASC');
        $query->orderBy($this->orderExpression($order));

        return new ActiveDataProvider([
            'query' => $query,
            'pagination' => ['pageSize' => self::PAGE_SIZE, 'pageParam' => 'oldal', 'pageSizeParam' => false],
            'sort' => false,
        ]);
    }

    /** mixed column => direction pairs and expressions as one ORDER BY expression */
    private function orderExpression(array $order): Expression
    {
        $parts = [];
        foreach ($order as $key => $item) {
            $parts[] = is_int($key) ? (string)$item : $key . ($item === SORT_DESC ? ' DESC' : ' ASC');
        }
        return new Expression(implode(', ', $parts));
    }
}
