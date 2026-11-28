<?php

namespace app\models;

/**
 * Something that can be commented on (an observation, a post; later plans...). A comment points to its target by one
 * nullable column of its own per kind (`comments.observation_id`, `comments.post_id`), exactly one of them is set,
 * see Comment::TARGETS.
 *
 * Adding a kind: a column + foreign key in `comments`, an entry in Comment::TARGETS with its relation, this interface
 * on the model, the hidden field in the comment forms is picked from Comment::TARGETS.
 */
interface CommentTarget
{
    /**
     * @return string the URL of the page that shows the comments, without a hash
     */
    public function getCommentUrl();

    /**
     * @return int|null who gets the notification about a new comment, null if nobody
     */
    public function getCommentOwnerId();

    /**
     * @return string plain text name of the target, e.g. the object of an observation or the title of a post
     */
    public function getCommentTitle();

    /**
     * @return string URL of a small picture of the target (notifications, the latest comments on the home page)
     */
    public function getCommentPicture();

    /**
     * @return string what the owner is notified about, the name of the commenter precedes it and the title follows
     * it, e.g. "hozzászólt az észlelésedhez:"
     */
    public function getCommentNotificationText();
}
