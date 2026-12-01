<?php
namespace app\controllers;

use app\components\discoveries\AdminOnly;
use app\components\discoveries\Discoveries;
use yii\web\Controller;

/**
 * Felfedezések (`/felfedezesek`): the list of the research topics, see README-felfedezesek.md. Every topic has its
 * own controller (e.g. GalaxyMorphologyController).
 */
class DiscoveryController extends Controller
{
    use AdminOnly;

    public function actionIndex()
    {
        return $this->render('index', ['topics' => Discoveries::getTopics()]);
    }
}
