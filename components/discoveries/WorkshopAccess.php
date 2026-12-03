<?php

namespace app\components\discoveries;

use app\models\User;
use Yii;
use yii\helpers\Url;
use yii\web\ForbiddenHttpException;

/**
 * For the controllers of Műhely (open to everyone since 2026-12-03): the actions of `memberActions()` need a login
 * (guests go to the login page), the ones of `adminActions()` an admin (others get a 403). Every page shows the
 * picture of `topic()` as its og:image (a view can still register its own).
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

    /** @return Topic|null the topic of the controller, its picture is the og:image of its pages */
    protected function topic(): ?Topic
    {
        return null;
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

        $image = $this->topic() ? $this->topic()->getImage() : null;
        if ($image) {
            $this->view->registerMetaTag(['property' => 'og:image', 'content' => Url::to($image, true)], 'og:image');
        }

        return parent::beforeAction($action);
    }
}
