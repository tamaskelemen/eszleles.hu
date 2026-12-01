<?php

namespace app\components\discoveries;

use app\components\discoveries\galaxy\GalaxyMorphology;
use app\models\User;
use Yii;

/**
 * Felfedezések (`/felfedezesek`): what the citizen science pipeline finds in the images, one page per research topic.
 * Admins only for now. See README-felfedezesek.md.
 */
class Discoveries
{
    /** the topics, in the order of the list */
    const TOPICS = [
        GalaxyMorphology::class,
    ];

    /** @return Topic[] */
    public static function getTopics(): array
    {
        return array_map(function ($class) {
            return new $class();
        }, self::TOPICS);
    }

    /** whether the visitor can see Felfedezések */
    public static function isVisible(): bool
    {
        /** @var User|null $user */
        $user = Yii::$app->user->getIdentity();

        return $user !== null && $user->isAdmin();
    }
}
