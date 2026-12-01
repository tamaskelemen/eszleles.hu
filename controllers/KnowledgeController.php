<?php

namespace app\controllers;

use app\components\Flash;
use app\models\KnowledgeArticle;
use app\models\KnowledgeCategory;
use app\models\KnowledgeRevision;
use app\models\User;
use Yii;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The knowledge base ("Tudástár", /tudastar): articles in categories. Everybody can read it, the moderators and the
 * admins write it in the browser (KnowledgeArticle::canEdit()), only the admins delete articles. Every saved version
 * is kept (KnowledgeRevision) and can be brought back.
 */
class KnowledgeController extends Controller
{
    /** @var string[] the actions of the editors */
    const EDIT_ACTIONS = [
        'create', 'update', 'delete', 'history', 'revision', 'restore',
        'categories', 'category-create', 'category-update', 'category-delete',
    ];

    /** @var int the most search results shown */
    const SEARCH_LIMIT = 50;

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['POST'],
                    'restore' => ['POST'],
                    'category-delete' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function beforeAction($action)
    {
        if (in_array($action->id, self::EDIT_ACTIONS, true)) {
            if (Yii::$app->user->isGuest) {
                Yii::$app->user->loginRequired();
                return false;
            }
            if (!KnowledgeArticle::canEdit($this->getVisitor())) {
                throw new ForbiddenHttpException('A Tudástárat a moderátorok és az adminok szerkesztik.');
            }
        }

        return parent::beforeAction($action);
    }

    /**
     * The categories with their articles, or the results of a search.
     *
     * @param string|null $q the search
     * @return string
     */
    public function actionIndex($q = null)
    {
        $q = trim((string)$q);
        if ($q !== '') {
            $results = KnowledgeArticle::find()->search($q)->with('category')->limit(self::SEARCH_LIMIT)->all();

            return $this->render('search', ['q' => $q, 'results' => $results]);
        }

        return $this->render('index', [
            'categories' => KnowledgeCategory::findOrdered()->with('articles')->all(),
            'latest' => KnowledgeArticle::find()->latestFirst()->with('category')->limit(5)->all(),
        ]);
    }

    /**
     * @param string $slug
     * @return string
     * @throws NotFoundHttpException
     */
    public function actionCategory($slug)
    {
        $category = KnowledgeCategory::findOne(['slug' => (string)$slug]);
        if ($category === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $this->render('category', ['category' => $category]);
    }

    /**
     * @param int $id
     * @param string|null $slug the title in the URL; a wrong or missing one is redirected to the right one
     * @return string|Response
     * @throws NotFoundHttpException
     */
    public function actionView($id, $slug = null)
    {
        $article = $this->findArticle($id);

        if ($slug !== $article->slug) {
            return $this->redirect($article->getUrl(), 301);
        }

        $siblings = KnowledgeArticle::find()->ofCategory($article->category_id)->ordered()
            ->select(['id', 'title', 'slug', 'sort'])->all();

        return $this->render('view', ['article' => $article, 'siblings' => $siblings]);
    }

    /**
     * @param int|null $kategoria the category it is written in
     * @return string|Response
     * @throws \Exception
     */
    public function actionCreate($kategoria = null)
    {
        $article = new KnowledgeArticle(['category_id' => $kategoria !== null ? (int)$kategoria : null]);

        if (KnowledgeCategory::find()->count() == 0) {
            Flash::addWarning('Előbb hozz létre egy kategóriát.');

            return $this->redirect(['/knowledge/category-create']);
        }

        if ($article->load(Yii::$app->request->post()) && $article->saveAll(Yii::$app->user->id)) {
            Flash::addSuccess('A cikk elkészült.');

            return $this->redirect($article->getUrl());
        }

        return $this->render('form', ['article' => $article]);
    }

    /**
     * @param int $id
     * @return string|Response
     * @throws NotFoundHttpException
     * @throws \Exception
     */
    public function actionUpdate($id)
    {
        $article = $this->findArticle($id);

        if ($article->load(Yii::$app->request->post()) && $article->saveAll(Yii::$app->user->id)) {
            Flash::addSuccess('A módosítást elmentettük.');

            return $this->redirect($article->getUrl());
        }

        return $this->render('form', ['article' => $article]);
    }

    /**
     * Marks the article deleted (SoftDelete), its revisions stay.
     *
     * @param int $id
     * @return Response
     * @throws ForbiddenHttpException
     * @throws NotFoundHttpException
     * @throws \Throwable
     */
    public function actionDelete($id)
    {
        if (!KnowledgeArticle::canDelete($this->getVisitor())) {
            throw new ForbiddenHttpException('Cikket csak admin törölhet.');
        }

        $article = $this->findArticle($id);
        $article->delete();
        Flash::addSuccess('A cikket töröltük.');

        return $this->redirect($article->category->getUrl());
    }

    /**
     * The saved versions of an article, latest first.
     *
     * @param int $id the article
     * @return string
     * @throws NotFoundHttpException
     */
    public function actionHistory($id)
    {
        $article = $this->findArticle($id);
        $revisions = $article->getRevisions()->with('user', 'restoredFrom')
            ->select(['id', 'article_id', 'user_id', 'category_id', 'title', 'restored_from_id', 'created_at'])->all();

        return $this->render('history', ['article' => $article, 'revisions' => $revisions]);
    }

    /**
     * An earlier version of an article.
     *
     * @param int $id the revision
     * @return string
     * @throws NotFoundHttpException
     */
    public function actionRevision($id)
    {
        $revision = $this->findRevision($id);
        $article = $revision->article;
        if ($article->isDeleted()) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        $latestId = $article->getRevisions()->select('id')->limit(1)->scalar();

        return $this->render('revision', [
            'revision' => $revision,
            'article' => $article,
            'isCurrent' => (int)$latestId === (int)$revision->id,
        ]);
    }

    /**
     * Brings an earlier version back: it is saved as a new revision, so the one it replaces stays in the history too.
     *
     * @param int $id the revision
     * @return Response
     * @throws NotFoundHttpException
     * @throws \Exception
     */
    public function actionRestore($id)
    {
        $revision = $this->findRevision($id);
        $article = $revision->article;
        if ($article->isDeleted()) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        // the category may have been deleted since; then it stays where it is now
        $article->category_id = $revision->category !== null ? $revision->category_id : $article->category_id;
        $article->title = $revision->title;
        $article->summary = $revision->summary;
        $article->body = $revision->body;

        if ($article->saveAll(Yii::$app->user->id, $revision->id)) {
            Flash::addSuccess('Visszaállítottuk a korábbi változatot.');
        } else {
            Flash::addDanger('A korábbi változat nem állítható vissza: ' . implode(' ', $article->getFirstErrors()));
        }

        return $this->redirect($article->getUrl());
    }

    /**
     * The categories to edit.
     *
     * @return string
     */
    public function actionCategories()
    {
        $counts = KnowledgeArticle::find()->select(['count(*)', 'category_id'])->groupBy('category_id')
            ->indexBy('category_id')->column();

        return $this->render('categories', [
            'categories' => KnowledgeCategory::findOrdered()->all(),
            'counts' => $counts,
        ]);
    }

    /**
     * @return string|Response
     */
    public function actionCategoryCreate()
    {
        $category = new KnowledgeCategory();

        if ($category->load(Yii::$app->request->post()) && $category->save()) {
            Flash::addSuccess('A kategória elkészült.');

            return $this->redirect(['/knowledge/categories']);
        }

        return $this->render('category-form', ['category' => $category]);
    }

    /**
     * @param int $id
     * @return string|Response
     * @throws NotFoundHttpException
     */
    public function actionCategoryUpdate($id)
    {
        $category = $this->findCategory($id);

        if ($category->load(Yii::$app->request->post()) && $category->save()) {
            Flash::addSuccess('A módosítást elmentettük.');

            return $this->redirect(['/knowledge/categories']);
        }

        return $this->render('category-form', ['category' => $category]);
    }

    /**
     * Only an empty category can be deleted (the deleted articles count too, they keep their category for a restore).
     *
     * @param int $id
     * @return Response
     * @throws NotFoundHttpException
     * @throws \Throwable
     */
    public function actionCategoryDelete($id)
    {
        $category = $this->findCategory($id);

        if (!$category->isEmpty()) {
            Flash::addDanger('Csak üres kategória törölhető. Előbb tedd át a cikkeit egy másik kategóriába.');
        } else {
            $category->delete();
            Flash::addSuccess('A kategóriát töröltük.');
        }

        return $this->redirect(['/knowledge/categories']);
    }

    /**
     * @param int $id
     * @return KnowledgeArticle
     * @throws NotFoundHttpException
     */
    private function findArticle($id)
    {
        $article = KnowledgeArticle::find()->ofId((int)$id)->with('category', 'updater')->one();
        if ($article === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $article;
    }

    /**
     * @param int $id
     * @return KnowledgeRevision
     * @throws NotFoundHttpException
     */
    private function findRevision($id)
    {
        $revision = KnowledgeRevision::find()->where(['id' => (int)$id])->with('article', 'user', 'category')->one();
        if ($revision === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $revision;
    }

    /**
     * @param int $id
     * @return KnowledgeCategory
     * @throws NotFoundHttpException
     */
    private function findCategory($id)
    {
        $category = KnowledgeCategory::findOne((int)$id);
        if ($category === null) {
            throw new NotFoundHttpException('A keresett oldal nem található');
        }

        return $category;
    }

    /**
     * @return User|null
     */
    private function getVisitor()
    {
        /** @var User|null $user */
        $user = Yii::$app->user->getIdentity();

        return $user;
    }
}
