<?php

namespace app\components\news;

use app\components\news\types\Announcement;
use app\components\news\types\BlogPost;
use app\models\NewsItem;
use app\models\Post;

/**
 * Keeps the news item of a post (an Announcement or a BlogPost item) in step with the post: one item at the time it
 * was written, members only for an internal announcement.
 */
class PostNews
{
    const SUBJECT = 'post';

    /**
     * @param Post $post saved, with its created_at
     * @throws \yii\db\Exception if the item can not be saved
     */
    public static function sync(Post $post)
    {
        $item = NewsItem::find()->ofSubject(self::SUBJECT, $post->id)->ofTypes([Announcement::KEY, BlogPost::KEY])->one() ?? new NewsItem([
            'subject_type' => self::SUBJECT,
            'subject_id' => $post->id,
            'created_at' => $post->created_at,
        ]);

        $item->type = $post->isAnnouncement() ? Announcement::KEY : BlogPost::KEY;
        $item->user_id = $post->user_id;
        $item->published_at = $post->created_at;
        $item->members_only = !$post->is_public;

        if (!$item->save()) {
            throw new \yii\db\Exception('A hír mentése nem sikerült.', $item->errors);
        }

        // the items of its comments follow an internal announcement made public or the other way round
        NewsItem::updateAll(['members_only' => !$post->is_public], ['subject_type' => self::SUBJECT, 'subject_id' => $post->id]);
    }

    /**
     * @param Post $post deleted
     */
    public static function forget(Post $post)
    {
        // the items of its comments too
        NewsItem::deleteAll(['subject_type' => self::SUBJECT, 'subject_id' => $post->id]);
    }

    /**
     * Fills the subject of the items with their Post (with its author and the number of its comments).
     *
     * @param NewsItem[] $items
     */
    public static function loadPosts(array $items)
    {
        $ids = array_unique(array_map(function (NewsItem $item) {
            return $item->subject_id;
        }, $items));
        $posts = Post::find()->andWhere(['id' => $ids])->with('user')->indexBy('id')->all();
        Post::loadCommentCounts($posts);

        foreach ($items as $item) {
            $item->subject = $posts[$item->subject_id] ?? null;
        }
    }
}
