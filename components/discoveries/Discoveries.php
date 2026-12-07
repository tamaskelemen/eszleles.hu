<?php

namespace app\components\discoveries;

use app\components\discoveries\galaxy\GalaxyMorphology;
use app\components\discoveries\radio\RadioMeteors;
use app\components\discoveries\variable\VariableStars;
use app\models\User;
use Yii;

/**
 * Műhely (`/muhely`): what the citizen science pipeline finds in the images, one page per research topic.
 * Open to everyone (2026-12-03, was admins only): members upload, admins run the worker buttons. See README-muhely.md.
 */
class Discoveries
{
    /** the topics, in the order of the list */
    const TOPICS = [
        GalaxyMorphology::class,
        VariableStars::class,
        RadioMeteors::class,
    ];

    /** @return Topic[] */
    public static function getTopics(): array
    {
        return array_map(function ($class) {
            return new $class();
        }, self::TOPICS);
    }

    /** whether the visitor can see Műhely: everyone */
    public static function isVisible(): bool
    {
        return true;
    }

    /** whether the visitor may upload to Műhely: the members */
    public static function canUpload(): bool
    {
        return !Yii::$app->user->isGuest;
    }

    /** whether the visitor may delete an upload of this user: its owner and the admins */
    public static function canDelete(int $ownerId): bool
    {
        return self::canUpload() && ((int)Yii::$app->user->id === $ownerId || self::isAdmin());
    }

    /** whether the visitor is an admin (the buttons that queue worker jobs) */
    public static function isAdmin(): bool
    {
        /** @var User|null $user */
        $user = Yii::$app->user->getIdentity();

        return $user !== null && $user->isAdmin();
    }
}
