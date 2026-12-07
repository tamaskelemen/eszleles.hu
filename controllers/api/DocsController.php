<?php

namespace app\controllers\api;

use Yii;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\Response;

/**
 * The API documentation (`/api/docs`): Swagger UI (`web/swagger-ui`) over `docs/openapi.yaml`. Members only, guests
 * go to the login page.
 */
class DocsController extends Controller
{
    const SPEC = '@app/docs/openapi.yaml';

    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [['allow' => true, 'roles' => ['@']]],
            ],
        ];
    }

    /**
     * @return string
     */
    public function actionIndex()
    {
        return $this->render('index', ['specVersion' => filemtime(Yii::getAlias(self::SPEC))]);
    }

    /**
     * @return Response the OpenAPI description
     */
    public function actionSpec()
    {
        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('Content-Type', 'application/yaml; charset=UTF-8');
        $response->content = file_get_contents(Yii::getAlias(self::SPEC));

        return $response;
    }
}
