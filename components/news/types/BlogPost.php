<?php

namespace app\components\news\types;

use app\components\news\NewsTypes;

/**
 * A blog of a member.
 */
class BlogPost extends PostType
{
    const KEY = 'blog_post';

    /**
     * @inheritdoc
     */
    public function getKey()
    {
        return self::KEY;
    }

    /**
     * @inheritdoc
     */
    public function getLabel()
    {
        return 'Blog';
    }

    /**
     * @inheritdoc
     */
    public function getGroup()
    {
        return NewsTypes::GROUP_BLOG;
    }
}
