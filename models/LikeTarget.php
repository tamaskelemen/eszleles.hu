<?php

namespace app\models;

/**
 * Something that can be liked ("Tetszik"): a post (blog or announcement), a news item without a likeable subject of
 * its own (earned badges, NewsType::acceptsLikes()); later plans... Never an
 * observation (no like race, README-hirek.md). A like points to its target by one nullable column of its own per kind
 * (`likes.post_id`, `likes.news_item_id`), exactly one of them is set, see Like::TARGETS.
 *
 * Adding a kind: a column + foreign key in `likes` (and in the CHECK constraint), the same column in `notifications`
 * (its unique index with the type, NotificationsQuery if the target can be soft deleted) and in `activities`
 * (Activity::log()), an entry in Like::TARGETS, this interface on the model, then render
 * `//_common-items/_like` where the target is shown (load the states with Likes::load() for a list).
 */
interface LikeTarget
{
    /**
     * @return int|null who is notified about the likes, null if nobody
     */
    public function getLikeOwnerId();

    /**
     * @param int|null $userId null for a guest
     * @return bool whether the user may see (and so like) it
     */
    public function isLikeableBy($userId);

    /**
     * @return string where the notification about the likes leads
     */
    public function getLikeUrl();

    /**
     * @return string plain text name of the target, e.g. the title of a post
     */
    public function getLikeTitle();

    /**
     * @return string URL of a small picture of the target (notifications)
     */
    public function getLikePicture();

    /**
     * @return string what the owner is notified about, "N embernek" precedes it and the title follows it, e.g.
     * "tetszik a blogod:"
     */
    public function getLikeNotificationText();
}
