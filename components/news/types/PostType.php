<?php

namespace app\components\news\types;

use app\components\news\FeedComments;
use app\components\news\NewsType;
use app\components\news\PostNews;
use app\models\NewsItem;

/**
 * A post written on the site, the subject is the Post; kept in step by PostNews. Shown as a big card
 * (views/news/_post.php).
 */
abstract class PostType extends NewsType
{
    /**
     * @inheritdoc
     */
    public function prepare(array $items)
    {
        PostNews::loadPosts($items);

        $targets = [];
        foreach ($items as $item) {
            if ($item->subject !== null && $item->user !== null) {
                $targets[] = [$item, $item->subject];
            }
        }
        FeedComments::load($targets);
    }

    /**
     * @inheritdoc
     */
    public function isShown(NewsItem $item)
    {
        return $item->subject !== null && $item->user !== null;
    }
}
