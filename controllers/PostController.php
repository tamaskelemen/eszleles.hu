<?php

namespace app\controllers;

use app\components\feed\InvalidCursorException;
use app\components\feed\PostsSource;
use app\components\Flash;
use app\models\CommentSearch;
use app\models\forms\CommentForm;
use app\models\Notification;
use app\models\Post;
use app\widgets\InfiniteList;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The posts: blogs of the members and announcements of the admin (written in AdminController), see README-hirek.md.
 */
class PostController extends Controller
{
    /** @var int announcements in the first batch of /kozlemenyek */
    const ANNOUNCEMENTS_FIRST = 10;
    const ANNOUNCEMENTS_BATCH = 10;

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['create', 'update', 'delete'],
                'rules' => [
                    ['allow' => true, 'roles' => ['@']],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * A post with its comments.
     *
     * @param int $id
     * @param string|null $slug the title in the URL; a wrong or missing one is redirected to the right one
     * @return string|Response
     * @throws NotFoundHttpException
     */
    public function actionView($id, $slug = null)
    {
        $post = $this->findModel($id);

        if (!$post->isVisibleTo(Yii::$app->user->id)) {
            // an internal announcement, e.g. from a notification after logging out
            return Yii::$app->user->loginRequired();
        }

        if ($slug !== $post->slug) {
            return $this->redirect($post->getUrl(), 301);
        }

        Notification::markSeen(Yii::$app->user->id, $post->id, 'post_id');

        return $this->render('view', [
            'post' => $post,
            'commentForm' => new CommentForm(['post_id' => $post->id]),
            'commentData' => (new CommentSearch(['post_id' => $post->id]))->searchThreads(),
        ]);
    }

    /**
     * All the announcements, latest first, in full.
     *
     * @return string
     */
    public function actionAnnouncements()
    {
        return $this->render('announcements', [
            'list' => [
                'source' => new PostsSource(null, Yii::$app->user->id, true),
                'url' => ['/post/announcement-items'],
                'first' => self::ANNOUNCEMENTS_FIRST,
                'listOptions' => ['class' => 'posts'],
                'itemOptions' => ['class' => 'posts__item'],
                'emptyText' => 'Még nincs közlemény.',
            ],
        ]);
    }

    /**
     * The next batch of the announcements, see InfiniteList.
     *
     * @param string|null $utana cursor of the batch
     * @param bool $osszes whether all the rest is asked for
     * @return array
     * @throws BadRequestHttpException
     */
    public function actionAnnouncementItems($utana = null, $osszes = false)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        try {
            return InfiniteList::respond(
                new PostsSource(null, Yii::$app->user->id, true),
                $utana,
                $osszes ? null : self::ANNOUNCEMENTS_BATCH,
                ['class' => 'posts__item']
            );
        } catch (InvalidCursorException $e) {
            throw new BadRequestHttpException('Hibás lapozás.');
        }
    }

    /**
     * A new blog.
     *
     * @return string|Response
     * @throws ForbiddenHttpException
     * @throws \Exception
     */
    public function actionCreate()
    {
        $user = Yii::$app->user->getIdentity();
        if (!Post::canCreate($user)) {
            throw new ForbiddenHttpException('Nem írhatsz blogot.');
        }

        $post = new Post(['kind' => Post::KIND_BLOG, 'user_id' => $user->id, 'is_public' => true]);

        if ($post->load(Yii::$app->request->post()) && $post->saveAll()) {
            Flash::addSuccess('A blogod megjelent.');

            return $this->redirect($post->getUrl());
        }

        return $this->render('form', ['post' => $post]);
    }

    /**
     * @param int $id
     * @return string|Response
     * @throws ForbiddenHttpException
     * @throws NotFoundHttpException
     * @throws \Exception
     */
    public function actionUpdate($id)
    {
        $post = $this->findModel($id);

        if ($post->isAnnouncement()) {
            // edited in the admin area
            return $this->redirect(['/admin/announcement-update', 'id' => $post->id]);
        }

        if (!$post->canUpdate(Yii::$app->user->getIdentity())) {
            throw new ForbiddenHttpException('Ezt a blogot nem módosíthatod.');
        }

        if ($post->load(Yii::$app->request->post()) && $post->saveAll()) {
            Flash::addSuccess('A módosítást elmentettük.');

            return $this->redirect($post->getUrl());
        }

        return $this->render('form', ['post' => $post]);
    }

    /**
     * @param int $id
     * @return Response
     * @throws ForbiddenHttpException
     * @throws NotFoundHttpException
     * @throws \Throwable
     */
    public function actionDelete($id)
    {
        $post = $this->findModel($id);

        if (!$post->canDelete(Yii::$app->user->getIdentity())) {
            throw new ForbiddenHttpException('Ezt nem törölheted.');
        }

        $post->delete();
        Flash::addSuccess($post->isAnnouncement() ? 'A közleményt töröltük.' : 'A blogot töröltük.');

        return $this->redirect($post->isAnnouncement()
            ? ['/admin/announcements']
            : ['/user/profile', 'id' => $post->user_id, '#' => 'blog']);
    }

    /**
     * @param int $id
     * @return Post
     * @throws NotFoundHttpException
     */
    private function findModel($id)
    {
        $post = Post::find()->ofId((int)$id)->with('user')->one();
        if ($post === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $post;
    }
}
