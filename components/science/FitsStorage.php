<?php

namespace app\components\science;

use app\models\science\FitsFile;
use app\models\science\FitsUpload;
use app\models\science\Job;
use Yii;
use yii\db\Expression;

/**
 * The files of Műhely / Változócsillagok (README-valtozocsillagok.md) in the FITS directory (`params['scienceFitsDir']`,
 * outside web/, mounted read-write into the worker as /fits):
 *
 * - `incoming/<upload id>/<file id>.<ext>`: an uploaded FITS until the worker has processed it (then it deletes it);
 * - `previews/<file id>.jpg`, `previews/<file id>_t.jpg`: the auto-stretched previews written by the worker.
 *
 * The app (www-data) and the worker (uid 10001) both write here, so the directories are world-writable; nothing in
 * it is served directly, the previews go through the controller (admins only).
 */
class FitsStorage
{
    /** the most bytes of one upload */
    const MAX_TOTAL_BYTES = 500 * 1024 * 1024;
    /** the bytes of one request of the browser (under the usual post_max_size of 8 MB) */
    const CHUNK_BYTES = 4 * 1024 * 1024;
    /** the most files of one upload (a night's raw frames) */
    const MAX_FILES = 1000;
    const EXTENSIONS = ['fit', 'fits', 'fts', 'fz'];
    /** an upload left half way (the browser was closed) is deleted after this many hours */
    const ABANDONED_HOURS = 24;

    public static function root(): string
    {
        $root = Yii::getAlias(Yii::$app->params['scienceFitsDir']);
        foreach (['', '/incoming', '/previews'] as $dir) {
            self::makeDir($root . $dir);
        }
        return $root;
    }

    public static function absolute(string $relative): string
    {
        return self::root() . '/' . ltrim($relative, '/');
    }

    public static function extension(string $name): ?string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return in_array($extension, self::EXTENSIONS, true) ? $extension : null;
    }

    /** the path of a file that is being uploaded, relative to the root */
    public static function incomingPath(FitsFile $file): string
    {
        return "incoming/{$file->upload_id}/{$file->id}." . self::extension($file->original_name);
    }

    /**
     * Appends a chunk sent by the browser.
     * @param int $offset where the chunk starts; it must be where the file ends now (a repeated chunk is ignored)
     * @return bool whether the file is complete
     */
    public static function append(FitsFile $file, int $offset, string $bytes): bool
    {
        if ($file->status !== FitsFile::STATUS_UPLOADING) {
            throw new \RuntimeException('Ez a fájl már feltöltődött.');
        }
        if ($offset + strlen($bytes) <= $file->received_bytes) {
            // sent again after a lost answer: it is there already
            return $file->received_bytes >= $file->size_bytes;
        }
        if ($offset !== (int)$file->received_bytes) {
            throw new \RuntimeException("Hibás sorrend: a fájlból {$file->received_bytes} bájt van meg, a darab $offset-nál kezdődik.");
        }
        if ($offset + strlen($bytes) > $file->size_bytes) {
            throw new \RuntimeException('A fájl nagyobb, mint amit a feltöltés elején megadott.');
        }

        if ($file->path === null) {
            $file->path = self::incomingPath($file);
            self::makeDir(dirname(self::absolute($file->path)));
        }

        $path = self::absolute($file->path);
        if (file_put_contents($path, $bytes, FILE_APPEND | LOCK_EX) !== strlen($bytes)) {
            throw new \RuntimeException('A fájl írása nem sikerült.');
        }
        @chmod($path, 0666);

        $file->received_bytes = $offset + strlen($bytes);
        $file->save(false, ['path', 'received_bytes']);

        return $file->received_bytes >= $file->size_bytes;
    }

    /**
     * A complete file: checked to be a FITS, then queued for the worker (or failed with the reason).
     */
    public static function complete(FitsFile $file, ?int $userId)
    {
        $path = self::absolute($file->path);
        $start = (string)@file_get_contents($path, false, null, 0, 30);

        if (strncmp($start, 'SIMPLE  =', 9) !== 0) {
            @unlink($path);
            $file->setAttributes(['status' => FitsFile::STATUS_FAILED, 'message' => 'Ez nem FITS fájl.',
                'path' => null, 'fits_deleted_at' => new Expression('now()')], false);
            $file->save(false);
            return;
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $file->status = FitsFile::STATUS_QUEUED;
            $file->save(false, ['status']);
            $job = new Job([
                'kind' => Job::KIND_FITS_FILE,
                'fits_file_id' => $file->id,
                'reason' => Job::REASON_UPLOAD,
                'priority' => Job::PRIORITY_UPLOAD,
                'requested_by' => $userId,
                // the file is deleted after the first attempt, a second one would find nothing
                'max_attempts' => 1,
            ]);
            if (!$job->save()) {
                throw new \RuntimeException('A feladat mentése nem sikerült: ' . json_encode($job->getErrors()));
            }
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /** deletes the files of an upload (the FITS files still there and the previews); the rows are the caller's */
    public static function deleteFiles(FitsUpload $upload)
    {
        foreach ($upload->files as $file) {
            foreach ([$file->path, $file->preview_path, $file->thumbnail_path] as $relative) {
                if ($relative) {
                    @unlink(self::absolute($relative));
                }
            }
        }
        @rmdir(self::root() . "/incoming/{$upload->id}");
    }

    /**
     * Deletes the files left half way (the browser was closed during the upload) and the uploads that have nothing
     * else; run by `php yii science/fits-cleanup` and when the list of the uploads is opened.
     * @return int the number of files deleted
     */
    public static function cleanupAbandoned(): int
    {
        $files = FitsFile::find()
            ->where(['status' => FitsFile::STATUS_UPLOADING])
            ->andWhere(['<', 'created_at', new Expression("now() - interval '" . self::ABANDONED_HOURS . " hours'")])
            ->all();

        foreach ($files as $file) {
            if ($file->path) {
                @unlink(self::absolute($file->path));
            }
            $file->setAttributes(['status' => FitsFile::STATUS_FAILED, 'message' => 'A feltöltés félbemaradt.',
                'path' => null, 'fits_deleted_at' => new Expression('now()')], false);
            $file->save(false);
        }

        return count($files);
    }

    private static function makeDir(string $dir)
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
            // the umask would take the group's and the others' write away; the worker is another user
            @chmod($dir, 0777);
        }
    }
}
