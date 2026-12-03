<?php
namespace app\controllers;

use app\components\discoveries\Discoveries;
use app\components\discoveries\Topic;
use app\components\discoveries\WorkshopAccess;
use app\components\discoveries\variable\VariableStars;
use app\components\discoveries\variable\Aavso;
use app\components\discoveries\variable\Ztf;
use app\components\Flash;
use app\components\science\FitsStorage;
use app\models\science\FitsFile;
use app\models\science\FitsUpload;
use app\models\science\Job;
use app\models\science\VariableMeasurement;
use app\models\science\VariableStar;
use app\models\science\VariableStarSearch;
use app\models\SkyObject;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Query;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Műhely / Változócsillagok (`/muhely/valtozocsillagok`): the list of the stars measured (index, each row opens its
 * details and light curve via starPanel) and the FITS uploads processed by the worker, see README-valtozocsillagok.md. The browser reads the headers, creates the upload (create), then sends every file in
 * chunks (chunk); a complete file is queued for the worker. The FITS files are deleted after processing, the previews
 * are served by the preview action.
 */
class VariableStarController extends Controller
{
    use WorkshopAccess;

    protected function topic(): ?Topic
    {
        return new VariableStars();
    }

    protected function memberActions(): array
    {
        return ['upload', 'create', 'chunk', 'delete'];
    }

    const PAGE_SIZE = 20;

    public function behaviors()
    {
        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'create' => ['POST'],
                    'chunk' => ['POST'],
                    'delete' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * The stars met in the FITS files, filtered and paged; a row opens its details and light curve (starPanel).
     */
    public function actionIndex()
    {
        FitsStorage::cleanupAbandoned();

        $search = new VariableStarSearch();
        $dataProvider = $search->search(Yii::$app->request->get());

        return $this->render('index', ['search' => $search, 'dataProvider' => $dataProvider,
            'uploadCount' => (int)FitsUpload::find()->count()]);
    }

    /**
     * The details of one star with its light curve, the content of its opened row on the list, as HTML.
     */
    public function actionStarPanel(int $id)
    {
        $star = $this->findStar($id);

        return $this->renderPartial('_star-panel', ['star' => $star, 'measurements' => $this->starMeasurements($id)]);
    }

    /**
     * The uploads, newest first, with the counts of their files by status.
     */
    public function actionUploads()
    {
        FitsStorage::cleanupAbandoned();

        $dataProvider = new ActiveDataProvider([
            'query' => FitsUpload::find()->with('user')->orderBy(['id' => SORT_DESC]),
            'pagination' => ['pageSize' => self::PAGE_SIZE],
            'sort' => false,
        ]);
        $ids = array_map(function (FitsUpload $u) { return $u->id; }, $dataProvider->getModels());

        $counts = [];
        $rows = (new Query())
            ->select(['upload_id', 'status', 'solved' => "count(*) FILTER (WHERE solve_status = 'solved')", 'n' => 'count(*)',
                'bytes' => 'sum(size_bytes)', 'thumbnail' => 'min(id) FILTER (WHERE thumbnail_path IS NOT NULL)',
                'first' => 'min(mid_time)', 'last' => 'max(mid_time)'])
            ->from(FitsFile::tableName())
            ->where(['upload_id' => $ids])
            ->groupBy(['upload_id', 'status'])
            ->all();
        foreach ($rows as $row) {
            $c = &$counts[$row['upload_id']];
            $c['statuses'][$row['status']] = (int)$row['n'];
            $c['files'] = ($c['files'] ?? 0) + (int)$row['n'];
            $c['solved'] = ($c['solved'] ?? 0) + (int)$row['solved'];
            $c['bytes'] = ($c['bytes'] ?? 0) + (int)$row['bytes'];
            $c['thumbnail'] = $c['thumbnail'] ?? ($row['thumbnail'] ? (int)$row['thumbnail'] : null);
            // a group without times (files still uploading or failed before the header) has null here; min() and
            // max() of an empty array throw on PHP 8
            $times = array_filter([$c['first'] ?? null, $row['first']]);
            $c['first'] = $times ? min($times) : null;
            $times = array_filter([$c['last'] ?? null, $row['last']]);
            $c['last'] = $times ? max($times) : null;
            unset($c);
        }

        return $this->render('uploads', ['dataProvider' => $dataProvider, 'counts' => $counts]);
    }

    /** the form */
    public function actionUpload()
    {
        return $this->render('upload', ['upload' => new FitsUpload()]);
    }

    /**
     * Creates the upload and its files (names and sizes; the bytes come in the chunks), as JSON.
     * POST: note, target, files[i][name], files[i][size]
     */
    public function actionCreate()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $request = Yii::$app->request;
        $files = $request->post('files');

        if (!is_array($files) || !$files) {
            return $this->jsonError('Nincs kiválasztott fájl.');
        }
        if (count($files) > FitsStorage::MAX_FILES) {
            return $this->jsonError('Egyszerre legfeljebb ' . FitsStorage::MAX_FILES . ' fájl tölthető fel.');
        }

        $total = 0;
        foreach ($files as $file) {
            $name = is_array($file) ? trim((string)($file['name'] ?? '')) : '';
            $size = is_array($file) ? (int)($file['size'] ?? 0) : 0;
            if ($name === '' || $size <= 0) {
                return $this->jsonError('Hibás fájladatok.');
            }
            if (FitsStorage::extension($name) === null) {
                return $this->jsonError("Nem FITS fájl: $name (" . implode(', ', FitsStorage::EXTENSIONS) . ')');
            }
            $total += $size;
        }
        if ($total > FitsStorage::MAX_TOTAL_BYTES) {
            return $this->jsonError('Egy feltöltés legfeljebb ' . (FitsStorage::MAX_TOTAL_BYTES / 1024 / 1024) . ' MB lehet.');
        }

        $upload = new FitsUpload(['user_id' => Yii::$app->user->id]);
        $upload->load($request->post(), '');
        if (!$upload->validate()) {
            return $this->jsonError(implode(' ', $upload->getFirstErrors()));
        }
        $this->resolveTarget($upload);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $upload->save(false);
            $created = [];
            foreach ($files as $i => $file) {
                $row = new FitsFile([
                    'upload_id' => $upload->id,
                    'original_name' => mb_substr(basename(trim($file['name'])), 0, 255),
                    'size_bytes' => (int)$file['size'],
                ]);
                $row->save(false);
                $created[] = ['index' => $i, 'id' => $row->id];
            }
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }

        return [
            'id' => $upload->id,
            'url' => \yii\helpers\Url::to(['view', 'id' => $upload->id]),
            'chunkBytes' => FitsStorage::CHUNK_BYTES,
            'files' => $created,
        ];
    }

    /**
     * One chunk of a file, the raw body; `offset` is where it starts in the file. The last one queues the file.
     */
    public function actionChunk(int $id, int $offset)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $file = FitsFile::findOne($id);
        if ($file === null) {
            throw new NotFoundHttpException('A fájl nem található.');
        }
        // only into one's own upload
        if ((int)$file->upload->user_id !== (int)Yii::$app->user->id) {
            throw new ForbiddenHttpException('Ez nem a te feltöltésed.');
        }

        $bytes = Yii::$app->request->getRawBody();
        if ($bytes === '' || strlen($bytes) > FitsStorage::CHUNK_BYTES) {
            throw new BadRequestHttpException('Hibás adatdarab.');
        }

        try {
            $complete = FitsStorage::append($file, $offset, $bytes);
        } catch (\RuntimeException $e) {
            Yii::$app->response->statusCode = 409;
            return ['error' => $e->getMessage(), 'received' => (int)$file->received_bytes];
        }

        if ($complete && $file->status === FitsFile::STATUS_UPLOADING) {
            FitsStorage::complete($file, Yii::$app->user->id);
        }

        return ['received' => (int)$file->received_bytes, 'complete' => $complete, 'status' => $file->status,
            'message' => $file->message];
    }

    /**
     * One upload: its files with the progress, the header values and the plate solving.
     */
    public function actionView(int $id)
    {
        $upload = $this->findUpload($id);
        $files = FitsFile::find()->where(['upload_id' => $id])->with('lastJob')->orderBy(['id' => SORT_ASC])->all();
        $measurements = [];
        $rows = VariableMeasurement::find()
            ->where(['fits_file_id' => array_map(function (FitsFile $f) { return $f->id; }, $files)])
            ->with('star')
            ->all();
        foreach ($rows as $row) {
            $measurements[$row->fits_file_id][] = $row;
        }

        return $this->render('view', ['upload' => $upload, 'files' => $files, 'measurements' => $measurements]);
    }

    /**
     * The progress of an upload, as JSON, for the page while the worker is busy with it.
     */
    public function actionStatus(int $id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $this->findUpload($id);

        $files = FitsFile::find()->select(['id', 'status', 'stage'])->where(['upload_id' => $id])->all();
        $pending = 0;
        $states = [];
        foreach ($files as $file) {
            $pending += $file->isPending() ? 1 : 0;
            $states[$file->id] = $file->status . '/' . $file->stage;
        }

        return ['pending' => $pending, 'states' => $states];
    }

    /**
     * The preview of a processed file (`meret=kicsi`: the thumbnail).
     */
    public function actionPreview(int $id, string $meret = '')
    {
        $file = FitsFile::findOne($id);
        $relative = $file ? ($meret === 'kicsi' ? $file->thumbnail_path : $file->preview_path) : null;
        $path = $relative ? FitsStorage::absolute($relative) : null;

        if ($path === null || !is_file($path)) {
            throw new NotFoundHttpException('Nincs előnézet.');
        }

        return Yii::$app->response->sendFile($path, null, ['mimeType' => 'image/jpeg', 'inline' => true]);
    }

    /**
     * The glossary of the variable star types (VariableTypes), the texts of the info tips in one page.
     */
    public function actionTypes()
    {
        return $this->render('types', ['present' => array_keys(VariableStarSearch::getCategoryOptions())]);
    }

    /**
     * One star: its light curve from every upload (folded by the VSX period when there is one) and its measurements.
     */
    public function actionStar(int $id)
    {
        return $this->render('star', ['star' => $this->findStar($id), 'measurements' => $this->starMeasurements($id)]);
    }

    /**
     * The AAVSO observations around our measurements of a star, as JSON for the comparison chart of the star page
     * (`web/js/light-curve-compare.js`): status, observations (jd, mag, err, band, limit, obscode), truncated,
     * error, from, to; and the stored ZTF g light curve in `ztf` (`Ztf::observations()`).
     */
    public function actionStarAavso(int $id)
    {
        // members only, like the chart (_star-compare.php)
        if (Yii::$app->user->isGuest) {
            throw new ForbiddenHttpException('Az AAVSO-összevetés csak bejelentkezve érhető el.');
        }
        $star = $this->findStar($id);
        Yii::$app->response->format = Response::FORMAT_JSON;
        $window = Aavso::window($star, $this->starMeasurements($id));
        // the ZTF g light curve is ours already (collected by the worker), only read
        $ztf = Ztf::observations($star);
        if ($window === null) {
            return ['status' => Aavso::STATUS_OK, 'observations' => [], 'truncated' => false, 'error' => null,
                'ztf' => $ztf];
        }
        // a slow answer must not hold the session of the other requests
        Yii::$app->session->close();
        return Aavso::observations($star, $window[0], $window[1]) + ['ztf' => $ztf];
    }

    /**
     * Deletes an upload: its rows, the files still waiting, the previews (the jobs go with the files).
     */
    public function actionDelete(int $id)
    {
        $upload = $this->findUpload($id);
        if (!Discoveries::canDelete((int)$upload->user_id)) {
            throw new ForbiddenHttpException('Csak a saját feltöltésedet törölheted.');
        }
        if ($upload->getFiles()->where(['status' => FitsFile::STATUS_PROCESSING])->exists()) {
            Flash::addWarning('A feldolgozó éppen dolgozik egy fájlján, kicsit később törölhető.');
            return $this->redirect(['view', 'id' => $id]);
        }
        FitsStorage::deleteFiles($upload);
        $upload->delete();
        Flash::addSuccess('A feltöltés törölve.');

        return $this->redirect(['uploads']);
    }

    /**
     * The target as a deep sky object of the site (its position is a hint for the plate solving); anything else is
     * looked up by the worker as a VSX name.
     */
    private function resolveTarget(FitsUpload $upload)
    {
        if ($upload->target === null) {
            return;
        }
        $pattern = SkyObject::aliasPattern($upload->target);
        if ($pattern === null) {
            return;
        }
        $object = SkyObject::find()
            ->where(['id' => (new Query())->select('sky_object_id')->from('sky_object_aliases')->where(['alias' => $pattern[0]])])
            ->one();
        if ($object !== null && $object->ra !== null && $object->dec !== null) {
            $upload->target_sky_object_id = $object->id;
            $upload->target_ra = $object->ra;
            $upload->target_dec = $object->dec;
        }
    }

    private function findStar(int $id): VariableStar
    {
        $star = VariableStar::findOne($id);
        if ($star === null) {
            throw new NotFoundHttpException('A csillag nem található.');
        }
        return $star;
    }

    /** @return VariableMeasurement[] of a star, by time */
    private function starMeasurements(int $id): array
    {
        return VariableMeasurement::find()
            ->where(['variable_star_id' => $id])
            ->with('file.upload.user')
            ->orderBy(['jd' => SORT_ASC, 'id' => SORT_ASC])
            ->all();
    }

    private function findUpload(int $id): FitsUpload
    {
        $upload = FitsUpload::find()->where(['id' => $id])->with('user')->one();
        if ($upload === null) {
            throw new NotFoundHttpException('A feltöltés nem található.');
        }
        return $upload;
    }

    private function jsonError(string $message): array
    {
        Yii::$app->response->statusCode = 422;
        return ['error' => $message];
    }
}
