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
 *
 * The order may have several conditions: rendezes is a comma separated list of sort keys, each descending with a "-"
 * prefix, the first one counts most (e.g. "-amplitudo,nev"). Name and id break the remaining ties.
 */
class VariableStarSearch extends Model
{
    const PAGE_SIZE = 25;

    const STATUS_MEASURED = 'mert';
    const STATUS_LIMITS = 'hatar';
    const STATUS_ALL = 'mind';

    const SORT_MEASUREMENTS = 'meresek';
    const SORT_NAME = 'nev';
    const SORT_AMPLITUDE = 'amplitudo';
    const SORT_BRIGHTNESS = 'fenyesseg';
    const SORT_PERIOD = 'periodus';

    /** most measurements, then the brightest, then the largest measured amplitude first */
    const DEFAULT_SORT = '-' . self::SORT_MEASUREMENTS . ',' . self::SORT_BRIGHTNESS . ',-' . self::SORT_AMPLITUDE;

    /** @var string|null part of the name, spaces and case ignored */
    public $nev;
    /** @var string|null main category of the VSX type (VariableTypes) */
    public $kategoria;
    /** @var string|null band with a measured value */
    public $sav;
    /** @var string */
    public $allapot = self::STATUS_MEASURED;
    /** @var string the sort conditions, see the class comment */
    public $rendezes = self::DEFAULT_SORT;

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
            ['rendezes', 'filter', 'filter' => [self::class, 'normalizeSort']],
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

    /** the sort keys: label and the default direction (the one a new condition gets) */
    public static function getSortKeys(): array
    {
        return [
            self::SORT_NAME => ['label' => 'Név', 'dir' => SORT_ASC],
            self::SORT_PERIOD => ['label' => 'Periódus', 'dir' => SORT_ASC],
            self::SORT_MEASUREMENTS => ['label' => 'Mérések', 'dir' => SORT_DESC],
            self::SORT_BRIGHTNESS => ['label' => 'Fényesség', 'dir' => SORT_ASC],
            self::SORT_AMPLITUDE => ['label' => 'Amplitúdó', 'dir' => SORT_DESC],
        ];
    }

    /** what a direction of a key means, e.g. "legfényesebb elöl" */
    public static function getDirectionLabel(string $key, int $dir): string
    {
        $labels = [
            self::SORT_NAME => ['A → Z', 'Z → A'],
            self::SORT_PERIOD => ['legrövidebb elöl', 'leghosszabb elöl'],
            self::SORT_MEASUREMENTS => ['legkevesebb elöl', 'legtöbb elöl'],
            // magnitudes: the smaller is the brighter
            self::SORT_BRIGHTNESS => ['legfényesebb elöl', 'leghalványabb elöl'],
            self::SORT_AMPLITUDE => ['legkisebb elöl', 'legnagyobb elöl'],
        ];
        return $labels[$key][$dir === SORT_DESC ? 1 : 0];
    }

    /** the conditions of a rendezes value as key => SORT_ASC|SORT_DESC, unknown keys and repeats dropped */
    public static function parseSort($value): array
    {
        $keys = self::getSortKeys();
        $order = [];
        foreach (is_string($value) ? explode(',', $value) : [] as $part) {
            $part = trim($part);
            $dir = strpos($part, '-') === 0 ? SORT_DESC : SORT_ASC;
            $key = ltrim($part, '-');
            if (isset($keys[$key]) && !isset($order[$key])) {
                $order[$key] = $dir;
            }
        }
        return $order;
    }

    /** the rendezes value of conditions */
    public static function formatSort(array $order): string
    {
        $parts = [];
        foreach ($order as $key => $dir) {
            $parts[] = ($dir === SORT_DESC ? '-' : '') . $key;
        }
        return implode(',', $parts);
    }

    /** a rendezes value cleaned up, the default when nothing valid is left */
    public static function normalizeSort($value): string
    {
        return self::formatSort(self::parseSort($value)) ?: self::DEFAULT_SORT;
    }

    /** @return array the current conditions, key => SORT_ASC|SORT_DESC */
    public function getSortOrder(): array
    {
        return self::parseSort($this->rendezes);
    }

    /**
     * The rendezes value after a click on a key: with $add (shift-click, the + menu) the key becomes one more
     * condition, or its direction flips when it is one already; else it is the only condition (its direction flips
     * when it was the only one).
     */
    public function sortWith(string $key, bool $add = false): string
    {
        $order = $this->getSortOrder();
        $default = self::getSortKeys()[$key]['dir'];
        $flipped = isset($order[$key]) ? ($order[$key] === SORT_ASC ? SORT_DESC : SORT_ASC) : $default;
        if ($add) {
            $order[$key] = $flipped;
            return self::formatSort($order);
        }
        return self::formatSort([$key => array_keys($order) === [$key] ? $flipped : $default]);
    }

    /** the rendezes value with the direction of one condition flipped, in place */
    public function sortFlipped(string $key): string
    {
        $order = $this->getSortOrder();
        $order[$key] = ($order[$key] ?? SORT_DESC) === SORT_ASC ? SORT_DESC : SORT_ASC;
        return self::formatSort($order);
    }

    /** the rendezes value without one condition (the default when none is left) */
    public function sortWithout(string $key): string
    {
        $order = $this->getSortOrder();
        unset($order[$key]);
        return self::formatSort($order) ?: self::DEFAULT_SORT;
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

        $columns = [
            self::SORT_NAME => 's.name',
            self::SORT_PERIOD => 's.period',
            self::SORT_MEASUREMENTS => 'a.n_values %1$s, a.n_measurements',
            self::SORT_BRIGHTNESS => 'a.measured_min',
            self::SORT_AMPLITUDE => '(a.measured_max - a.measured_min)',
        ];
        // the stars without a VSX period always at the end, whatever the order
        $parts = ['(s.period IS NULL) ASC'];
        foreach ($this->getSortOrder() as $key => $dir) {
            $direction = $dir === SORT_DESC ? 'DESC' : 'ASC';
            // the stars without a value (period, measured value) last in both directions
            $parts[] = sprintf($columns[$key], $direction) . " $direction NULLS LAST";
        }
        if (!isset($this->getSortOrder()[self::SORT_NAME])) {
            $parts[] = 's.name ASC';
        }
        $parts[] = 's.id ASC';
        $query->orderBy(new Expression(implode(', ', $parts)));

        return new ActiveDataProvider([
            'query' => $query,
            'pagination' => ['pageSize' => self::PAGE_SIZE, 'pageParam' => 'oldal', 'pageSizeParam' => false],
            'sort' => false,
        ]);
    }
}
