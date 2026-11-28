<?php

namespace app\controllers;

use app\components\BadgeSync;
use app\components\Flash;
use app\components\feed\RelatedObservationsSource;
use app\components\related\RelatedObservations;
use app\models\Comment;
use app\models\forms\CommentForm;
use Yii;
use app\models\Observe;
use app\models\ObserveSearch;
use app\models\forms\DeepSkyForm;
use app\widgets\InfiniteList;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\filters\VerbFilter;
use yii\web\UploadedFile;

/**
 * ObserveController implements the CRUD actions for Observe model.
 */
class ObserveController extends Controller
{
    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['create', 'update', 'delete', 'comment', 'delete-comment'],
                'rules' => [
                    [
                        'actions' => ['create', 'update', 'comment'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                    [
                        'actions' => ['delete', 'delete-comment'],
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => function ($rule, $action) {
                            return Yii::$app->user->identity->isAdmin();
                        },
                    ],
                    [
                        'actions' => ['delete', 'delete-comment'],
                        'allow' => false,
                        'denyCallback' => function ($rule, $action) {
                            Flash::addWarning('Ehhez a művelethez nincs elég jogosultságod.');
                            return $this->goBack();
                        },
                    ],
                ],

            ],
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                    'delete' => ['POST'],
                    'delete-comment' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * Lists all Observe models.
     * @return mixed
     */
    public function actionIndex()
    {
        $searchModel = new ObserveSearch();
        $dataProvider = $searchModel->search(Yii::$app->request->queryParams);

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    public function actionSearch()
    {
        $searchModel = new ObserveSearch();
        $dataProvider = $searchModel->search(Yii::$app->request->queryParams);
        // for the sky map links
        $dataProvider->query->with('skyObjectLinks');

        return $this->render('search', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * Updates an existing Observe model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionUpdate($id)
    {
        $observe = Observe::find()->ofId($id)->ofUser(Yii::$app->user->id)->one();

        $deepSkyForm = new DeepSkyForm();

        $deepSkyForm->setAttributes($observe->attributes);

        if (empty($deepSkyForm)) {
            throw new NotFoundHttpException('The requested page does not exist.');
        }

        if ($deepSkyForm->load(Yii::$app->request->post())) {

            if ($deepSkyForm->register()) {
                return $this->redirect(['view', 'id' => $deepSkyForm->id]);
            }
        }

        return $this->render('update', [
            'model' => $deepSkyForm,
        ]);
    }

    /**
     * @return \yii\web\Response
     */
    public function actionComment()
    {
        $commentForm = new CommentForm();

        if ($commentForm->load(Yii::$app->request->post()) && $commentForm->add()) {

            Flash::addSuccess("A hozzászólás sikeresen mentve.");
            // under an observation or a post, see Comment::TARGETS
            return $this->redirect($commentForm->getSaved()->getUrl());
        }

        return $this->goBack();
    }

    /**
     * Deletes a comment (admins only), its replies go with it (foreign key), and so do its notifications; the news
     * items drop it by themselves.
     *
     * @param int $id
     * @return Response
     * @throws NotFoundHttpException
     */
    public function actionDeleteComment($id)
    {
        $comment = Comment::findOne($id);
        if ($comment === null) {
            throw new NotFoundHttpException('A hozzászólás nem található.');
        }

        $target = $comment->getTarget();
        $comment->delete();
        Flash::addSuccess('A hozzászólás törölve.');

        return $this->redirect($target !== null ? $target->getCommentUrl() . '#hozzaszolasok' : ['/site/index']);
    }

    /**
     * Deletes an existing Observe model.
     * If deletion is successful, the browser will be redirected to the 'index' page.
     * @param integer $id
     * @return mixed
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionDelete($id)
    {
        $model = $this->findModel($id);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            // deleteAll() does not do it
            foreach (Comment::find()->select('user_id')->distinct()->where(['observation_id' => $model->id])->column() as $userId) {
                BadgeSync::markChanged($userId);
            }

            // comments.observation_id has an ON DELETE NO ACTION foreign key
            Comment::deleteAll(['observation_id' => $model->id]);
            $model->delete();
            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }

        Flash::addSuccess('Az észlelés törölve.');

        return $this->redirect(Yii::$app->request->referrer ?: ['search']);
    }

    /**
     * The next batch of the related observations under an observation, see InfiniteList.
     * @param int $id
     * @param string|null $utana cursor of the batch
     * @return array
     * @throws NotFoundHttpException
     */
    public function actionRelated($id, $utana = null)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        return InfiniteList::respond(
            new RelatedObservationsSource($this->findModel($id)),
            $utana,
            RelatedObservations::BATCH
        );
    }

    /**
     * Finds the Observe model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param integer $id
     * @return Observe the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id)
    {
        if (($model = Observe::findOne($id)) !== null) {
            return $model;
        }

        throw new NotFoundHttpException('The requested page does not exist.');
    }
}
