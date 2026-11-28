<?php

namespace app\controllers;

use app\components\Email;
use app\components\EmailConfirmation;
use app\components\Flash;
use app\components\recommender\Recommender;
use app\components\SocialAuthAction;
use app\components\SocialLogin;
use app\models\Activity;
use app\models\CommentSearch;
use app\models\Post;
use app\models\forms\LostPasswordForm;
use app\models\forms\SignupForm;
use app\models\forms\SocialSignupForm;
use app\models\Observe;
use app\models\User;
use Yii;
use yii\authclient\ClientInterface;
use yii\db\Exception;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\filters\VerbFilter;
use app\models\LoginForm;
use app\models\ContactForm;

class SiteController extends Controller
{
    /** @var int announcements on the home page */
    const HOME_ANNOUNCEMENTS = 4;

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::className(),
                'only' => ['logout', 'auth', 'social-signup', 'social-connect'],
                'rules' => [
                    [
                        'actions' => ['auth', 'social-signup', 'social-connect'],
                        'allow' => true,
                        'roles' => ['?'],
                    ],
                    [
                        'actions' => ['auth', 'social-signup', 'social-connect'],
                        'allow' => false,
                        'denyCallback' => function ($rule, $action) {
                            return $this->goHome();
                        }
                    ],
                    [
                        'actions' => ['logout'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::className(),
                'actions' => [
                    'logout' => ['post'],
                    'social-connect' => ['post'],
                    'email-resend' => ['post'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function actions()
    {
        return [
            'auth' => [
                'class' => SocialAuthAction::class,
                'successCallback' => [$this, 'onAuthSuccess'],
                'cancelCallback' => [$this, 'onAuthCancel'],
            ],
            'error' => [
                'class' => 'yii\web\ErrorAction',
            ],
            'captcha' => [
                'class' => 'yii\captcha\CaptchaAction',
                'fixedVerifyCode' => YII_ENV_TEST ? 'testme' : null,
            ],
        ];
    }

    /**
     * @param $id
     * @throws NotFoundHttpException
     */
    public function actionObservation($id)
    {
        $observation = Observe::find()->ofId($id)->one();
        if ($observation == null) {
            throw new NotFoundHttpException("The requested page does not exists");
        }

        $controller = $observation->type;
        return $this->redirect(["/{$controller}/view", "id" => $id]);
    }

    /**
     * Displays homepage.
     *
     * @return string
     */
    public function actionIndex()
    {
        $latestObs = Observe::find()->orderBy(['uploaded_at' => SORT_DESC])->limit(8)->with('observer', 'comments', 'thumbnail')->all();
        $commentData = (new CommentSearch())->setLimit(4)->search();
        $commentData->pagination = false;
        // the comments of news items (welcomes, congratulations) are chatter for the Hírek
        $commentData->query->andWhere(['news_item_id' => null]);
        if (Yii::$app->user->isGuest) {
            // not the ones under internal announcements
            $commentData->query->andWhere(['or', ['post_id' => null], ['post_id' => Post::find()->select('id')->isPublic()]]);
        }

        return $this->render('index', [
            'latestObs' => $latestObs,
            'commentData' => $commentData,
            'announcements' => Post::find()->announcements()->isPublic()->latestFirst()->limit(self::HOME_ANNOUNCEMENTS)->all(),
            // the articles used to be on the home page, their old links (/#egterkep) lead to the posts
            'anchors' => Post::find()->select(['id', 'slug', 'anchor'])->andWhere(['not', ['anchor' => null]])->all(),
            'recommender' => new Recommender(RecommendController::createContext()),
            ]
        );
    }

    /**
     * Login action.
     *
     * @return Response|string
     */
    public function actionLogin()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->goHome();
        }

        $model = new LoginForm();
        if ($model->load(Yii::$app->request->post()) && $model->login()) {
            SocialLogin::connectPending($model->getUser());
            return $this->goBack();
        }

        if ($model->isUnconfirmed) {
            EmailConfirmation::remember($model->getUser());
        }

        $model->password = '';
        return $this->render('login', [
            'model' => $model,
        ]);
    }

    public function actionSignup()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->goHome();
        }

        $signupForm = new SignupForm();

        if ($signupForm->load(Yii::$app->request->post())) {
            try {
                $user = $signupForm->signup();
                if ($user !== null) {
                    return $this->startEmailConfirmation($user);
                }
            } catch (\Exception $e) {
                Yii::error($e, __METHOD__);
                Flash::addDanger('Belső hiba történt.');
            }
        }

        return $this->render('signup', [
            'signupForm' => $signupForm
        ]);
    }

    /**
     * Called after a successful login at the provider.
     *
     * @param ClientInterface $client
     * @return Response
     * @throws \Exception
     */
    public function onAuthSuccess(ClientInterface $client)
    {
        $profile = SocialLogin::getProfile($client);
        // nothing else is requested from the provider, so the access token should not stay in the session
        $client->setAccessToken(null);

        $account = SocialLogin::findAccount($profile);

        if ($account !== null) {
            $account->updateAttributes($profile);
            SocialLogin::clearPending();

            if ($account->user->isDeactivated()) {
                Flash::addWarning(User::DEACTIVATED_MESSAGE);
                return $this->redirect(['login']);
            }

            if (!$account->user->isEmailConfirmed()) {
                EmailConfirmation::remember($account->user);
                return $this->redirect(['email-sent']);
            }

            if (!SocialLogin::login($account->user, $account->provider)) {
                throw new Exception("Failed to log in user");
            }
            return $this->goBack('/');
        }

        SocialLogin::setPending($profile);

        if ($profile['email'] !== null && User::isEmailTaken($profile['email'])) {
            $name = $client->getTitle();
            Flash::addInfo("Ezzel az email címmel ({$profile['email']}) már van profil az oldalon. Lépj be a jelszavaddal, és összekapcsoljuk a {$name} fiókoddal. Ha elfelejtetted a jelszavad, kérj újat.");
            return $this->redirect(['login']);
        }

        return $this->redirect(['social-signup']);
    }

    /**
     * Called if the user cancels the login at the provider.
     *
     * @param ClientInterface $client
     * @return Response
     */
    public function onAuthCancel(ClientInterface $client)
    {
        Flash::addInfo("A belépést megszakítottad.");

        return $this->redirect(['login']);
    }

    /**
     * Finishes the registration with an external account.
     *
     * @return Response|string
     */
    public function actionSocialSignup()
    {
        $profile = SocialLogin::getPending();

        if ($profile === null) {
            return $this->redirect(['signup']);
        }

        $model = new SocialSignupForm($profile);

        if ($model->load(Yii::$app->request->post())) {
            try {
                $user = $model->signup();

                if ($user !== null) {
                    SocialLogin::clearPending();
                    // the address is typed in, the provider did not give one
                    if (!$user->isEmailConfirmed()) {
                        return $this->startEmailConfirmation($user);
                    }
                    SocialLogin::login($user, $profile['provider']);
                    Flash::addSuccess("Sikeres regisztráció!");
                    return $this->goBack('/');
                }
            } catch (\Exception $e) {
                Yii::error($e, __METHOD__);
                Flash::addDanger("Belső hiba történt.");
            }
        }

        return $this->render('social-signup', [
            'model' => $model,
            'providerName' => SocialLogin::getProviderName($profile['provider']),
        ]);
    }

    /**
     * The external account will be connected to the existing account the user logs in to.
     *
     * @return Response
     */
    public function actionSocialConnect()
    {
        SocialLogin::requestConnect();

        return $this->redirect(['login']);
    }

    public function actionLostPassword()
    {
        $lostPasswordForm = new LostPasswordForm();
        if (
            $lostPasswordForm->load(Yii::$app->request->post())
            && $lostPasswordForm->generateToken()
        ) {
            $user = User::findByEmail($lostPasswordForm->email);
            if ($user->isDeactivated()) {
                Flash::addWarning(User::DEACTIVATED_MESSAGE);
                return $this->redirect(['login']);
            }
            $result = Email::send(
                $user->email,
                "Elfelejtett jelszó",
                "password-reset",
                ['token' => $user->password_reset_token]
            );

            if ($result) {
                Flash::addSuccess("Emailben elküldtük a linket, ahol beállíthatja új jelszavát.");
                return $this->goHome();
            }
            Flash::addWarning("Az email elküldése közben hiba történt");
        }

        return $this->render('lost-password', ['model' => $lostPasswordForm]);
    }

    public function actionNewPassword($token)
    {
        $user = User::findByPasswordResetToken($token);

        if ($user == null) {
            throw new NotFoundHttpException("A keresett oldal nem található.");
        }
        if ($user->isDeactivated()) {
            Flash::addWarning(User::DEACTIVATED_MESSAGE);
            return $this->redirect(['login']);
        }
        // the link is sent to the address, so it is confirmed; but changing the password is no arrival, no welcome
        EmailConfirmation::confirm($user, false);
        EmailConfirmation::forget();

        if (Yii::$app->user->login($user)) {
            Activity::log($user->id, Activity::TYPE_LOGIN_RESET_LINK);
            SocialLogin::connectPending($user);
            $this->redirect("/user/change-password");

        }

    }

    /**
     * Sends the confirmation email to the new user and shows where to look for it.
     *
     * @param User $user
     * @return Response
     */
    private function startEmailConfirmation(User $user)
    {
        EmailConfirmation::remember($user);
        if (!EmailConfirmation::send($user)) {
            Flash::addWarning('A megerősítő email elküldése nem sikerült, kérj újat lent.');
        }

        return $this->redirect(['email-sent']);
    }

    /**
     * Tells the user who can not log in yet to confirm the address, and lets them get a new email.
     *
     * @return Response|string
     */
    public function actionEmailSent()
    {
        $user = EmailConfirmation::getRemembered();

        if ($user === null || $user->isEmailConfirmed()) {
            return $this->redirect(['login']);
        }

        return $this->render('email-sent', ['user' => $user]);
    }

    /**
     * @return Response
     */
    public function actionEmailResend()
    {
        $user = EmailConfirmation::getRemembered();

        if ($user === null || $user->isEmailConfirmed()) {
            return $this->redirect(['login']);
        }

        if (EmailConfirmation::send($user)) {
            Flash::addSuccess("Elküldtük a megerősítő linket a(z) {$user->email} címre.");
        } else {
            Flash::addWarning('Az email elküldése közben hiba történt, próbáld újra később.');
        }

        return $this->redirect(['email-sent']);
    }

    /**
     * The link of the confirmation email: confirms the address and logs the user in.
     *
     * @param string $token
     * @return Response
     */
    public function actionConfirmEmail($token)
    {
        $user = EmailConfirmation::findUser($token);

        // the token is removed at the confirmation, so a used link is not found either
        if ($user === null) {
            Flash::addInfo('Ez a link már nem érvényes. Ha már megerősítetted az email címed, egyszerűen lépj be.');
            return $this->redirect(['login']);
        }

        if ($user->isDeactivated()) {
            Flash::addWarning(User::DEACTIVATED_MESSAGE);
            return $this->redirect(['login']);
        }

        if (!EmailConfirmation::isTokenValid($token)) {
            EmailConfirmation::remember($user);
            Flash::addWarning('A megerősítő link lejárt. Kérj újat lent.');
            return $this->redirect(['email-sent']);
        }

        if (!EmailConfirmation::confirm($user)) {
            Flash::addDanger('Belső hiba történt.');
            return $this->redirect(['login']);
        }
        EmailConfirmation::forget();

        if (Yii::$app->user->login($user, SocialLogin::LOGIN_DURATION)) {
            $user->updateAttributes(['last_login' => new \yii\db\Expression('NOW()')]);
            Activity::log($user->id, Activity::TYPE_LOGIN);
        }
        Flash::addSuccess('Megerősítetted az email címed, üdv az Észlelés.hu-n!');

        return $this->goHome();
    }

    /**
     * Logout action.
     *
     * @return Response
     */
    public function actionLogout()
    {
        $userId = Yii::$app->user->id;

        if (Yii::$app->user->logout()) {
            Activity::log($userId, Activity::TYPE_LOGOUT);
        }

        return $this->goHome();
    }

    /**
     * @return string
     */
    public function actionFaq()
    {
        return $this->render("faq");
    }

    /**
     * Displays contact page.
     *
     * @return Response|string
     */
    public function actionContact()
    {
        $model = new ContactForm();
        if ($model->load(Yii::$app->request->post()) && $model->contact(Yii::$app->params['adminEmail'])) {
            Yii::$app->session->setFlash('contactFormSubmitted');

            return $this->refresh();
        }
        return $this->render('contact', [
            'model' => $model,
        ]);
    }

    /**
     * Displays about page.
     *
     * @return string
     */
    public function actionAbout()
    {
        return $this->render('about');
    }
}
