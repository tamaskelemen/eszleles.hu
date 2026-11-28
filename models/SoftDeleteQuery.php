<?php

namespace app\models;

/**
 * Leaves out the rows marked deleted (SoftDelete), in every query of the model: find(), findOne(), relations, count(),
 * subqueries... unless withDeleted() is called. The condition is added when the SQL is built, so where() does not
 * remove it and the query can be built again (e.g. count + rows of a data provider).
 *
 * Not covered: a relation joined with joinWith() (its condition is not used for the JOIN) and plain Query objects on
 * the table; add `<alias>.deleted_at IS NULL` to those by hand.
 */
trait SoftDeleteQuery
{
    /** @var bool */
    private $withDeleted = false;

    /**
     * @return $this the deleted rows too
     */
    public function withDeleted()
    {
        $this->withDeleted = true;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function prepare($builder)
    {
        if ($this->withDeleted) {
            return parent::prepare($builder);
        }

        $where = $this->where;
        list(, $alias) = $this->getTableNameAndAlias();
        $this->andWhere([$alias . '.deleted_at' => null]);

        try {
            return parent::prepare($builder);
        } finally {
            $this->where = $where;
        }
    }
}
