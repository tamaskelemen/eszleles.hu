<?php

namespace app\components\discoveries;

use app\models\User;
use Yii;
use yii\web\ForbiddenHttpException;

/**
 * For the controllers of Műhely (open to everyone since 2026-12-03): the actions of `memberActions()` need a login
 * (guests go to the login page), the ones of `adminActions()` an admin (others get a 403).
 */
trait WorkshopAccess
{
    /** @return string[] the action ids that need a login */
    protected function memberActions(): array
    {
        return [];
    }

    /** @return string[] the action ids for admins only */
    protected function adminActions(): array
    {
        return [];
    }

    public function beforeAction($action)
    {
        $user = Yii::$app->user;
        if (in_array($action->id, $this->memberActions(), true) || in_array($action->id, $this->adminActions(), true)) {
            if ($user->isGuest) {
                $user->loginRequired();
                return false;
            }
        }
        if (in_array($action->id, $this->adminActions(), true) && !Discoveries::isAdmin()) {
            throw new ForbiddenHttpException('Ehhez nincs jogosultságod.');
        }

        return parent::beforeAction($action);
    }
}
