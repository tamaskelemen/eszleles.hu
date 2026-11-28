<?php
namespace app\commands;

use app\components\news\types\ObservationComment;
use app\components\news\types\ObservationUpload;
use app\models\Comment;
use app\models\NewsItem;
use app\models\Observe;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * The news feed ("Hírek"), see README-hirek.md.
 */
class NewsController extends Controller
{
    /**
     * Builds the upload and comment items again from the observations and comments, grouped the same way as on the
     * site. It can be run any time; the other kinds of items are not touched.
     *
     * @param string|null $since only what happened from this day on (YYYY-MM-DD), e.g. to leave out old imports
     */
    public function actionRebuild($since = null)
    {
        $transaction = Yii::$app->db->beginTransaction();

        try {
            NewsItem::deleteAll(['type' => [ObservationUpload::KEY, ObservationComment::KEY]]);

            $observations = Observe::find()
                ->andWhere(['not', ['uploaded_at' => null]])
                ->andFilterWhere(['>=', 'uploaded_at', $since])
                ->orderBy(['uploaded_at' => SORT_ASC, 'id' => SORT_ASC]);
            foreach ($observations->each(500) as $observation) {
                ObservationUpload::record($observation, $observation->uploaded_at);
            }

            $comments = Comment::find()
                ->andWhere(['not', ['created_at' => null]])
                ->andFilterWhere(['>=', 'created_at', $since])
                ->orderBy(['created_at' => SORT_ASC, 'id' => SORT_ASC]);
            foreach ($comments->each(500) as $comment) {
                ObservationComment::record($comment, $comment->created_at);
            }

            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }

        foreach ([ObservationUpload::KEY, ObservationComment::KEY] as $type) {
            $this->stdout($type . ': ' . NewsItem::find()->andWhere(['type' => $type])->count() . " items\n");
        }

        return ExitCode::OK;
    }
}
