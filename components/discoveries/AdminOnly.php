<?php

namespace app\components\discoveries;

use yii\web\NotFoundHttpException;

/**
 * For the controllers of Felfedezések: while it is for admins only, the others get a 404 (as on /admin/tudomany).
 */
trait AdminOnly
{
    public function beforeAction($action)
    {
        if (!Discoveries::isVisible()) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return parent::beforeAction($action);
    }
}
