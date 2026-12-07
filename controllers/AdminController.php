<?php
namespace app\controllers;


use app\components\BadgeSync;
use app\components\EmailConfirmation;
use app\components\Flash;
use app\components\recommender\Stats;
use app\components\SkyLinker;
use app\components\SkyMap;
use app\models\Activity;
use app\models\ActivitySearch;
use app\models\IdentificationSearch;
use app\models\ObservationSkyObject;
use app\models\Observe;
use app\models\Post;
use app\models\RadioStation;
use app\models\SkyEvent;
use app\models\User;
use Yii;
use yii\data\ActiveDataProvider;
use yii\filters\VerbFilter;
use yii\helpers\Url;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

class AdminController extends Controller
{
    /** the pages moderators can use too, the rest is for the admins only */
    const MODERATOR_ACTIONS = [
        'identification', 'identify', 'identification-bulk',
        'sky-events', 'sky-event-create', 'sky-event-update', 'sky-event-delete',
    ];

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                    'delete' => ['POST'],
                    'identification-bulk' => ['POST'],
                    'sky-event-delete' => ['POST'],
                    'confirm-email' => ['POST'],
                    'reactivate' => ['POST'],
                    'role-update' => ['POST'],
                    'radio-station-token' => ['POST'],
                    'radio-station-revoke' => ['POST'],
                    'radio-station-delete' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * @param $action
     * @return bool
     * @throws NotFoundHttpException
     * @throws \Throwable
     * @throws \yii\web\BadRequestHttpException
     */
    public function beforeAction($action)
    {
        /** @var User|null $user */
        $user = Yii::$app->user->getIdentity();

        if ($user === null || !$user->isModerator()) {
            throw new NotFoundHttpException("A keresett oldal nem található");
        }

        if (!$user->isAdmin() && !in_array($action->id, self::MODERATOR_ACTIONS, true)) {
            // /admin itself leads the moderators to their first page
            if ($action->id === 'index') {
                $this->redirect(['/admin/identification']);
                return false;
            }
            throw new NotFoundHttpException("A keresett oldal nem található");
        }

        $this->layout = 'mainAdmin';
        return parent::beforeAction($action);
    }

    /**
     * Lists the activities of every user.
     * @return string
     */
    public function actionIndex()
    {
        $searchModel = new ActivitySearch();
        $dataProvider = $searchModel->search(Yii::$app->request->queryParams);

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * Lists the activities of a user.
     * @param int $id
     * @return string
     * @throws NotFoundHttpException
     */
    public function actionUser(int $id)
    {
        $user = User::findOne($id);

        if ($user === null) {
            throw new NotFoundHttpException("A keresett oldal nem található");
        }

        $searchModel = new ActivitySearch();
        $dataProvider = $searchModel->search(Yii::$app->request->queryParams, $user->id);

        return $this->render('user', [
            'user' => $user,
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * The moderators and the admins, and a search to give a role to anyone.
     * @param string|null $q part of the name or the email address
     * @return string
     */
    public function actionRoles($q = null)
    {
        $q = trim((string)$q);

        $staff = User::find()
            ->where(['or', ['role' => [User::ROLE_MODERATOR, User::ROLE_ADMIN]], ['id' => User::SUPERADMIN_ID]])
            ->orderBy(['id' => SORT_ASC])
            ->all();

        $found = [];
        if (mb_strlen($q) >= 2) {
            $found = User::find()
                ->where(['role' => User::ROLE_USER])
                ->andWhere(['not', ['id' => User::SUPERADMIN_ID]])
                ->andWhere(['or', ['ilike', 'name', $q], ['ilike', 'email', $q]])
                ->orderBy(['name' => SORT_ASC])
                ->limit(20)
                ->all();
        }

        return $this->render('roles', [
            'staff' => $staff,
            'found' => $found,
            'q' => $q,
        ]);
    }

    /**
     * @param int $id
     * @return \yii\web\Response
     * @throws NotFoundHttpException
     */
    public function actionRoleUpdate(int $id)
    {
        $user = User::findOne($id);
        if ($user === null) {
            throw new NotFoundHttpException("A keresett oldal nem található");
        }

        /** @var User $admin */
        $admin = Yii::$app->user->getIdentity();
        $role = Yii::$app->request->post('role');

        if (!$user->canRoleBeChangedBy($admin)) {
            Flash::addDanger("Ennek a felhasználónak a szerepkörét nem módosíthatod.");
        } elseif (!array_key_exists($role, User::getRoles())) {
            Flash::addDanger("Ismeretlen szerepkör.");
        } elseif ($user->role !== $role) {
            $user->role = $role;
            if ($user->save(false, ['role'])) {
                Activity::log($admin->id, Activity::TYPE_ROLE_CHANGE, null, ['target_user_id' => $user->id]);
                Flash::addSuccess(($user->name ?: $user->email) . " szerepköre mostantól: " . $user->getRoleLabel() . ".");
            } else {
                Flash::addDanger("Nem sikerült menteni.");
            }
        }

        return $this->redirect(['roles']);
    }

    /**
     * Reactivates a deactivated account, see User::reactivate(). Admins only (not in MODERATOR_ACTIONS).
     * @param int $id
     * @return \yii\web\Response
     * @throws NotFoundHttpException
     */
    public function actionReactivate(int $id)
    {
        $user = User::findOne($id);

        if ($user === null) {
            throw new NotFoundHttpException("A keresett oldal nem található");
        }

        if ($user->reactivate()) {
            Flash::addSuccess('A fiókot újraaktiváltuk, a felhasználó újra be tud lépni.');
        } else {
            Flash::addInfo('Ez a fiók nincs deaktiválva.');
        }

        return $this->redirect(['user', 'id' => $user->id]);
    }

    /**
     * Confirms the address of a user by hand, e.g. if the confirmation email does not arrive.
     * @param int $id
     * @return \yii\web\Response
     * @throws NotFoundHttpException
     */
    public function actionConfirmEmail(int $id)
    {
        $user = User::findOne($id);

        if ($user === null) {
            throw new NotFoundHttpException("A keresett oldal nem található");
        }

        $wasConfirmed = $user->isEmailConfirmed();
        // logged under the admin, not as if the user did it
        if (EmailConfirmation::confirm($user, true, false)) {
            if (!$wasConfirmed) {
                Activity::log(Yii::$app->user->id, Activity::TYPE_EMAIL_CONFIRM_BY_ADMIN, null, ['target_user_id' => $user->id]);
            }
            Flash::addSuccess("Az email cím megerősítve.");
        } else {
            Flash::addDanger("Nem sikerült menteni.");
        }

        return $this->redirect(['user', 'id' => $user->id]);
    }

    /**
     * Lists the observations with the sky objects they are about.
     * @return string
     */
    public function actionIdentification()
    {
        $searchModel = new IdentificationSearch();
        $dataProvider = $searchModel->search(Yii::$app->request->queryParams);

        Url::remember('', 'identification');

        return $this->render('identification', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'counts' => IdentificationSearch::getCounts(),
        ]);
    }

    /**
     * Edits the sky objects of an observation.
     * @param int $id
     * @return string|\yii\web\Response
     * @throws NotFoundHttpException
     */
    public function actionIdentify(int $id)
    {
        $observe = Observe::findOne($id);

        if ($observe === null) {
            throw new NotFoundHttpException("A keresett oldal nem található");
        }

        $backUrl = Url::previous('identification') ?? Url::to(['/admin/identification']);
        $data = Yii::$app->request->post($observe->formName(), []);

        // the title is posted by the sky object input, without JavaScript an empty list would be saved
        if (isset($data['skyObjectTitle'])) {
            Yii::$app->db->transaction(function () use ($observe, $data) {
                $items = (array)($data['skyObjectItems'] ?? []);

                (new SkyLinker())->confirm($observe, $items);
                $observe->setHasNoSkyObject(empty($items));
            });

            Activity::log(Yii::$app->user->id, Activity::TYPE_IDENTIFICATION, $observe->id);
            Flash::addSuccess("Az azonosítást elmentettük: " . $observe->object_name);

            return $this->redirect($backUrl);
        }

        return $this->render('identify', [
            'model' => $observe,
            'backUrl' => $backUrl,
        ]);
    }

    /**
     * Approves the objects of the selected observations, or marks that they have no object.
     * @return \yii\web\Response
     */
    public function actionIdentificationBulk()
    {
        $request = Yii::$app->request;
        $ids = array_filter((array)$request->post('ids', []), 'ctype_digit');
        $observations = Observe::find()->where(['id' => $ids])->all();
        $isDismiss = $request->post('action') === 'dismiss';

        foreach ($observations as $observe) {
            if ($isDismiss) {
                $observe->setHasNoSkyObject(true);
            } else {
                ObservationSkyObject::updateAll(
                    ['status' => ObservationSkyObject::STATUS_CONFIRMED, 'reason' => null],
                    ['observation_id' => $observe->id, 'status' => ObservationSkyObject::STATUS_REVIEW]
                );
                // updateAll() does not do it
                BadgeSync::markChanged($observe->observer_id);
            }

            Activity::log(Yii::$app->user->id, Activity::TYPE_IDENTIFICATION, $observe->id);
        }

        // updateAll() does not do it
        SkyMap::clearCache();

        Flash::addSuccess("Elmentett észlelések száma: " . count($observations));

        return $this->redirect(Url::previous('identification') ?? ['/admin/identification']);
    }

    /**
     * Usage of the recommender of the home page.
     * @return string
     */
    public function actionRecommender()
    {
        return $this->render('recommender', [
            'events' => Stats::getAllEvents(),
            'daily' => Stats::getDaily(30),
            'last30' => Stats::getTotals(date('Y-m-d', strtotime('-29 days'))),
            'total' => Stats::getTotals(),
        ]);
    }

    /**
     * The celestial events of the news feed, latest first.
     * @return string
     */
    public function actionSkyEvents()
    {
        return $this->render('sky-events', [
            'dataProvider' => new ActiveDataProvider([
                'query' => SkyEvent::find()->orderBy(['event_at' => SORT_DESC]),
                'pagination' => ['pageSize' => 50],
            ]),
        ]);
    }

    /**
     * @return string|\yii\web\Response
     */
    public function actionSkyEventCreate()
    {
        return $this->editSkyEvent(new SkyEvent());
    }

    /**
     * @param int $id
     * @return string|\yii\web\Response
     * @throws NotFoundHttpException
     */
    public function actionSkyEventUpdate(int $id)
    {
        return $this->editSkyEvent($this->findSkyEvent($id));
    }

    /**
     * @param int $id
     * @return \yii\web\Response
     * @throws NotFoundHttpException
     */
    public function actionSkyEventDelete(int $id)
    {
        $this->findSkyEvent($id)->delete();
        Flash::addSuccess('Az égi eseményt töröltük, a hírek közül is.');

        return $this->redirect(['/admin/sky-events']);
    }

    /**
     * @param SkyEvent $event
     * @return string|\yii\web\Response
     */
    private function editSkyEvent(SkyEvent $event)
    {
        if ($event->load(Yii::$app->request->post()) && $event->saveWithNews()) {
            Flash::addSuccess('Az égi eseményt elmentettük, a Hírekben a megadott időpontokban jelenik meg.');

            return $this->redirect(['/admin/sky-events']);
        }

        return $this->render('sky-event-form', ['model' => $event]);
    }

    /**
     * The announcements, latest first. Deleting is /post/delete.
     * @return string
     */
    public function actionAnnouncements()
    {
        $dataProvider = new ActiveDataProvider([
            'query' => Post::find()->announcements()->with('user')->latestFirst(),
            'pagination' => ['pageSize' => 50],
            'sort' => false,
        ]);
        Post::loadCommentCounts($dataProvider->getModels());

        return $this->render('announcements', ['dataProvider' => $dataProvider]);
    }

    /**
     * @return string|\yii\web\Response
     * @throws \Exception
     */
    public function actionAnnouncementCreate()
    {
        return $this->editAnnouncement(new Post([
            'kind' => Post::KIND_ANNOUNCEMENT,
            'user_id' => Yii::$app->user->id,
            'is_public' => true,
        ]));
    }

    /**
     * @param int $id
     * @return string|\yii\web\Response
     * @throws NotFoundHttpException
     * @throws \Exception
     */
    public function actionAnnouncementUpdate(int $id)
    {
        $post = Post::find()->ofId($id)->announcements()->one();
        if ($post === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $this->editAnnouncement($post);
    }

    /**
     * @param Post $post
     * @return string|\yii\web\Response
     * @throws \Exception
     */
    private function editAnnouncement(Post $post)
    {
        $isNew = $post->isNewRecord;

        if ($post->load(Yii::$app->request->post()) && $post->saveAll()) {
            Flash::addSuccess($isNew
                ? 'A közlemény megjelent, minden tag értesítést kapott róla.'
                : 'A közleményt elmentettük (erről nem megy új értesítés).');

            return $this->redirect($post->getUrl());
        }

        return $this->render('announcement-form', ['post' => $post]);
    }

    /**
     * @param int $id
     * @return SkyEvent
     * @throws NotFoundHttpException
     */
    private function findSkyEvent(int $id)
    {
        $event = SkyEvent::findOne($id);
        if ($event === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $event;
    }

    /**
     * The radio meteor stations of Műhely (README-radiometeor.md). Admins only.
     * @return string
     */
    public function actionRadioStations()
    {
        return $this->render('radio-stations', [
            'stations' => RadioStation::find()->byName()->all(),
            'stats' => \app\components\radio\RadioCounts::getStats(RadioStation::find()->select('id')->column()),
        ]);
    }

    /**
     * @return string|\yii\web\Response
     */
    public function actionRadioStationCreate()
    {
        return $this->editRadioStation(new RadioStation());
    }

    /**
     * @param int $id
     * @return string|\yii\web\Response
     * @throws NotFoundHttpException
     */
    public function actionRadioStationUpdate(int $id)
    {
        return $this->editRadioStation($this->findRadioStation($id));
    }

    /**
     * A new API token for the station, shown once on its page; the old one stops working.
     * @param int $id
     * @return \yii\web\Response
     * @throws NotFoundHttpException
     */
    public function actionRadioStationToken(int $id)
    {
        $station = $this->findRadioStation($id);
        Yii::$app->session->setFlash('radioStationToken', $station->generateApiToken());

        return $this->redirect(['/admin/radio-station-update', 'id' => $station->id]);
    }

    /**
     * The token of the station stops working (e.g. it leaked), no new one is made.
     * @param int $id
     * @return \yii\web\Response
     * @throws NotFoundHttpException
     */
    public function actionRadioStationRevoke(int $id)
    {
        $station = $this->findRadioStation($id);
        $station->revokeApiToken();
        Flash::addSuccess('Az API tokent visszavontuk, az állomás nem tud adatot küldeni, amíg nem kap újat.');

        return $this->redirect(['/admin/radio-station-update', 'id' => $station->id]);
    }

    /**
     * Soft delete: the station disappears with its token, its counts are kept.
     * @param int $id
     * @return \yii\web\Response
     * @throws NotFoundHttpException
     * @throws \Throwable
     */
    public function actionRadioStationDelete(int $id)
    {
        $this->findRadioStation($id)->delete();
        Flash::addSuccess('Az állomást töröltük, az API tokenje sem működik már. Az adatai megmaradtak.');

        return $this->redirect(['/admin/radio-stations']);
    }

    /**
     * @param RadioStation $station
     * @return string|\yii\web\Response
     */
    private function editRadioStation(RadioStation $station)
    {
        $isNew = $station->isNewRecord;

        if ($station->load(Yii::$app->request->post()) && $station->save()) {
            if ($isNew) {
                // a new station gets its token at once, it is shown on its page
                Yii::$app->session->setFlash('radioStationToken', $station->generateApiToken());
            }
            Flash::addSuccess('Az állomást elmentettük.');

            return $this->redirect(['/admin/radio-station-update', 'id' => $station->id]);
        }

        return $this->render('radio-station-form', [
            'station' => $station,
            // removed at once, so the layout does not show it among the flash messages
            'token' => $isNew ? null : Yii::$app->session->getFlash('radioStationToken', null, true),
        ]);
    }

    /**
     * @param int $id
     * @return RadioStation
     * @throws NotFoundHttpException
     */
    private function findRadioStation(int $id): RadioStation
    {
        $station = RadioStation::find()->ofId($id)->one();
        if ($station === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $station;
    }
}
