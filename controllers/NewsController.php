<?php

namespace app\controllers;

use app\components\Features;
use app\components\feed\NewsSource;
use app\components\news\FeedComments;
use app\components\news\NewsTypes;
use app\models\CommentSearch;
use app\models\forms\CommentForm;
use app\models\Notification;
use app\widgets\InfiniteList;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The news feed ("Hírek"), see README-hirek.md. Members scroll it endlessly, guests see the first few items only.
 * While the `news` feature is off only admins can open it.
 */
class NewsController extends Controller
{
    /** Size of the first batch */
    const FIRST = 20;

    /** Size of the next batches */
    const BATCH = 10;

    /** Guests see this many items, then the login invitation */
    const GUEST_COUNT = 8;

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['items', 'comment'],
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
                // guests get no more than the first items, not even by asking for the batches themselves
                'denyCallback' => function () {
                    throw new ForbiddenHttpException('A további hírek megtekintéséhez lépj be.');
                },
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['comment' => ['POST']],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     * @throws NotFoundHttpException while the feed is switched off, except for admins
     */
    public function beforeAction($action)
    {
        if (!Features::isVisible(Features::NEWS)) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return parent::beforeAction($action);
    }

    /**
     * @param string|null $szuro filters of the left column, slugs of NewsTypes::getFilters() separated by commas;
     * guests see them disabled, so they get everything
     * @return string
     */
    public function actionIndex($szuro = null)
    {
        $user = Yii::$app->user;
        $filters = $user->isGuest ? [] : NewsTypes::parseFilters($szuro);
        $source = NewsSource::withFilters($user->getId(), $filters);

        if ($user->isGuest) {
            $page = $source->fetch(null, self::GUEST_COUNT);

            return $this->render('index', [
                'source' => $source,
                'filters' => $filters,
                'guestItems' => $page->items,
                'guestHasMore' => $page->next !== null,
            ]);
        }

        return $this->render('index', [
            'source' => $source,
            'filters' => $filters,
            'list' => [
                'source' => $source,
                'url' => $filters ? ['/news/items', 'szuro' => implode(',', $filters)] : ['/news/items'],
                'first' => self::FIRST,
                'preload' => 600,
                'remember' => true,
                'emptyText' => $filters ? 'Nincs ilyen hír.' : 'Még nincs hír.',
                'listOptions' => ['class' => 'news-feed'],
                'itemOptions' => ['class' => 'news-feed__item'],
            ],
        ]);
    }

    /**
     * One item on its own page, where the time of the item leads. Guests are sent to the feed. An item with comments
     * of its own (NewsType::acceptsComments()) shows all of them here with the replies, instead of the comment box.
     *
     * @param int $id
     * @return string|Response
     * @throws NotFoundHttpException
     */
    public function actionView($id)
    {
        $user = Yii::$app->user;

        if ($user->isGuest) {
            return $this->redirect(['/news/index']);
        }

        $source = new NewsSource($user->getId());
        $item = $source->fetchOne($id);

        if ($item === null) {
            throw new NotFoundHttpException('Ez a hír nem található, talán törölték.');
        }

        $comments = null;
        if ($item->acceptsComments()) {
            $item->comments = null;
            Notification::markSeen($user->id, $item->id, 'news_item_id');
            $comments = [
                'commentForm' => new CommentForm(['news_item_id' => $item->id]),
                'commentData' => (new CommentSearch(['news_item_id' => $item->id]))->searchThreads(),
            ];
        }

        return $this->render('view', ['source' => $source, 'item' => $item, 'comments' => $comments]);
    }

    /**
     * The next batch of the feed, see InfiniteList.
     *
     * @param string|null $utana cursor of the batch
     * @param string|null $szuro filters, as on the page
     * @return array
     */
    public function actionItems($utana = null, $szuro = null)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        return InfiniteList::respond(
            NewsSource::withFilters(Yii::$app->user->getId(), NewsTypes::parseFilters($szuro)),
            $utana,
            self::BATCH,
            ['class' => 'news-feed__item']
        );
    }

    /**
     * A comment sent from the comment box of the feed (FeedComments), saved like any other comment.
     *
     * @return array `html` = the box again with the new comment, or `error`
     */
    public function actionComment()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $form = new CommentForm();
        // only first level comments from the feed
        $form->load(Yii::$app->request->post());
        $form->parent_id = null;
        $column = $form->getTargetColumn();
        $box = $column !== null ? FeedComments::find($column, $form->$column) : null;

        if ($box === null) {
            Yii::$app->response->statusCode = 404;

            return ['error' => 'Ez már nem található, talán törölték.'];
        }

        if (!$form->add()) {
            Yii::$app->session->removeFlash('warning');
            Yii::$app->response->statusCode = 422;
            $errors = $form->getFirstErrors();

            return ['error' => $errors ? reset($errors) : 'A hozzászólás mentése nem sikerült.'];
        }

        return ['html' => $this->renderPartial('_comments', ['box' => FeedComments::find($column, $form->$column)])];
    }
}
