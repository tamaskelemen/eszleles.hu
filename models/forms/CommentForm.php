<?php
namespace app\models\forms;

use app\components\Flash;
use app\components\news\types\ObservationComment;
use app\components\news\types\PostComment;
use app\models\Activity;
use app\models\Comment;
use app\models\Notification;
use Yii;
use yii\base\Model;
use yii\db\Exception;

/**
 * A new comment or reply under something that can be commented on (Comment::TARGETS); exactly one of the target
 * columns is set.
 */
class CommentForm extends Model
{
    public $id;
    public $comment;
    public $observation_id;
    public $post_id;
    public $news_item_id;
    public $parent_id;

    public function rules()
    {
        return [
            [['comment'], 'required', 'message' => 'A mező kitöltése kötelező!'],
            ['comment', 'string'],
            [['observation_id', 'post_id', 'news_item_id', 'parent_id'], 'integer'],
            [['observation_id'], function () {
                if ($this->getTargetColumn() === null) {
                    $this->addError('comment', 'Nem derül ki, mihez szólsz hozzá.');
                }
            }, 'skipOnEmpty' => false],
        ];
    }

    public function attributeLabels()
    {
        return [
            'comment' => 'Új hozzászólás',
        ];
    }

    /**
     * @return string|null the column of the target that is set, e.g. 'post_id'
     */
    public function getTargetColumn()
    {
        foreach (array_keys(Comment::TARGETS) as $column) {
            if ($this->$column !== null && $this->$column !== '') {
                return $column;
            }
        }

        return null;
    }

    public function add()
    {
        if (!$this->validate()) {
            return false;
        }

        $comment = new Comment();
        $comment->comment = $this->comment;
        $column = $this->getTargetColumn();
        $comment->$column = $this->$column;
        $comment->parent_id = $this->parent_id;
        $comment->user_id = Yii::$app->user->getIdentity()->id;

        $transaction = Yii::$app->db->beginTransaction();
        try {
            if (!$comment->save()) {
                throw new Exception("A hozzászólás mentése nem sikerült.");
            }

            Notification::createForComment($comment);
            $transaction->commit();
            $this->id = $comment->id;
            Activity::log($comment->user_id, Activity::TYPE_COMMENT, $comment->observation_id, [
                'post_id' => $comment->post_id,
                'comment_id' => $comment->id,
            ]);
            // the comments of news items are not news themselves
            if ($comment->observation_id !== null) {
                ObservationComment::record($comment);
            } elseif ($comment->post_id !== null) {
                PostComment::record($comment);
            }

            return true;
        } catch (\Exception $exception) {
            $transaction->rollBack();
            Flash::addWarning($exception->getMessage());
            return false;
        }
    }

    /**
     * @return Comment|null the saved comment
     */
    public function getSaved()
    {
        return $this->id !== null ? Comment::findOne($this->id) : null;
    }
}
