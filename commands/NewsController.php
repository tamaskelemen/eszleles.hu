<?php
namespace app\commands;

use app\components\news\types\BadgeEarned;
use app\components\news\types\MoonPhase;
use app\components\news\types\NewMember;
use app\components\news\types\ObservationComment;
use app\components\news\types\PostComment;
use app\components\news\types\ObservationUpload;
use app\models\Comment;
use app\models\NewsItem;
use app\models\Observe;
use app\models\UserBadge;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Query;

/**
 * The news feed ("Hírek"), see README-hirek.md.
 */
class NewsController extends Controller
{
    /** The types built from the data, the others (e.g. posts) are not touched */
    const TYPES = [NewMember::KEY, ObservationUpload::KEY, ObservationComment::KEY, PostComment::KEY, BadgeEarned::KEY];

    /**
     * Builds the welcome, upload, comment and badge items again from the data, grouped the same way as on the site.
     * It can be run any time; the other kinds of items are not touched. Items with comments or likes of their own (a
     * welcome, badges) are kept, comments are never deleted; the welcome and the badges are not recorded twice.
     *
     * @param string|null $since only what happened from this day on (YYYY-MM-DD), e.g. to leave out old imports
     */
    public function actionRebuild($since = null)
    {
        $transaction = Yii::$app->db->beginTransaction();

        try {
            NewsItem::deleteAll(['and', ['type' => self::TYPES], ['not exists', (new Query())
                ->from('comments')
                ->where('comments.news_item_id = news_items.id')], ['not exists', (new Query())
                ->from('likes')
                ->where('likes.news_item_id = news_items.id')]]);

            // the welcome when the email address is confirmed
            $confirmed = (new Query())
                ->select(['id', 'email_confirmed_at'])
                ->from('users')
                ->andWhere(['not', ['email_confirmed_at' => null]])
                ->andFilterWhere(['>=', 'email_confirmed_at', $since])
                ->orderBy(['email_confirmed_at' => SORT_ASC, 'id' => SORT_ASC]);
            foreach ($confirmed->each(500) as $row) {
                NewMember::record($row['id'], $row['email_confirmed_at']);
            }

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
                if ($comment->observation_id !== null) {
                    ObservationComment::record($comment, $comment->created_at);
                } else {
                    PostComment::record($comment, $comment->created_at);
                }
            }

            $badges = UserBadge::find()
                ->andWhere(['not', ['earned_at' => null]])
                ->andFilterWhere(['>=', 'earned_at', $since])
                ->orderBy(['earned_at' => SORT_ASC, 'id' => SORT_ASC]);
            foreach ($badges->each(500) as $badge) {
                BadgeEarned::record($badge, $badge->earned_at);
            }

            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }

        foreach (self::TYPES as $type) {
            $this->stdout($type . ': ' . NewsItem::find()->andWhere(['type' => $type])->count() . " items\n");
        }

        return ExitCode::OK;
    }

    /**
     * Adds the main phases of the Moon to the feed ahead, each shows up at its time. It can be run any time, it only
     * adds the missing ones; run it e.g. monthly from cron to keep a year ahead.
     *
     * @param int $months how far ahead
     * @param string|null $since from this day (YYYY-MM-DD), today if not given
     */
    public function actionMoon($months = 12, $since = null)
    {
        $from = $since === null ? strtotime('today') : strtotime($since);
        if ($from === false) {
            $this->stderr("Invalid day: $since\n");

            return ExitCode::USAGE;
        }

        $count = MoonPhase::recordBetween($from, strtotime('+' . (int)$months . ' months'));
        $this->stdout("$count new moon phases.\n");

        return ExitCode::OK;
    }
}
