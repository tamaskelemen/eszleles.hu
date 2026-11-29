<?php

namespace app\controllers;

use app\components\Likes;
use app\models\Like;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The like ("Tetszik") button, see components/Likes and views/_common-items/_like.php.
 */
class LikeController extends Controller
{
    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    ['allow' => true, 'roles' => ['@']],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['set' => ['POST']],
            ],
        ];
    }

    /**
     * Likes or unlikes a target and returns its button as it is now.
     * POST: `column` (Like::TARGETS), `id`, `like` (1 = like, 0 = unlike).
     *
     * @return array `html` of the button
     * @throws NotFoundHttpException
     * @throws \yii\db\Exception
     */
    public function actionSet()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $request = Yii::$app->request;
        $userId = Yii::$app->user->id;

        $target = Like::findTarget((string)$request->post('column'), $request->post('id'));
        if ($target === null || !$target->isLikeableBy($userId)) {
            throw new NotFoundHttpException('Ez már nem található, talán törölték.');
        }

        Likes::set($userId, $target, (bool)$request->post('like'));

        return ['html' => $this->renderPartial('//_common-items/_like', ['target' => $target])];
    }
}
