<?php
namespace app\controllers;

use app\components\discoveries\WorkshopAccess;
use app\components\discoveries\Discoveries;
use yii\web\Controller;

/**
 * Műhely (`/muhely`): the list of the research topics, see README-muhely.md. Every topic has its
 * own controller (e.g. GalaxyMorphologyController).
 */
class DiscoveryController extends Controller
{
    use WorkshopAccess;

    public function actionIndex()
    {
        return $this->render('index', ['topics' => Discoveries::getTopics()]);
    }
}
