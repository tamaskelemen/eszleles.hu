<?php

namespace app\components\news\types;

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
    }

    /**
     * @inheritdoc
     */
    public function isShown(NewsItem $item)
    {
        return $item->subject !== null && $item->user !== null;
    }
}
