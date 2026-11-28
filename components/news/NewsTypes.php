<?php

namespace app\components\news;

/**
 * The kinds of items of the news feed ("Hírek"), see README-hirek.md and NewsType.
 */
class NewsTypes
{
    const GROUP_COMMUNITY = 'community';
    const GROUP_SKY = 'sky';
    const GROUP_ANNOUNCEMENT = 'announcement';
    const GROUP_BLOG = 'blog';
    const GROUP_PLAN = 'plan';

    /** @var string[] the NewsType classes, only these are shown */
    const TYPES = [
        types\ObservationUpload::class,
        types\ObservationComment::class,
        types\NewMember::class,
        types\BadgeEarned::class,
        types\MoonPhase::class,
        types\SkyEventWarning::class,
        types\SkyEventNow::class,
        types\Announcement::class,
        types\BlogPost::class,
        types\PostComment::class,
    ];

    /** @var NewsType[]|null indexed by key */
    private static $types;

    /**
     * @return string[] Hungarian names indexed by group
     */
    public static function getGroups()
    {
        return [
            self::GROUP_COMMUNITY => 'Közösség',
            self::GROUP_SKY => 'Égi események',
            self::GROUP_ANNOUNCEMENT => 'Közlemények',
            self::GROUP_BLOG => 'Blog',
            self::GROUP_PLAN => 'Észlelési tervek',
        ];
    }

    /**
     * @return NewsType[] indexed by key
     */
    public static function getAll()
    {
        if (self::$types === null) {
            self::$types = [];
            foreach (self::TYPES as $class) {
                /** @var NewsType $type */
                $type = new $class();
                self::$types[$type->getKey()] = $type;
            }
        }

        return self::$types;
    }

    /**
     * @param string $key
     * @return NewsType|null
     */
    public static function get($key)
    {
        return self::getAll()[$key] ?? null;
    }

    /**
     * @param string[] $groups
     * @return string[] keys of the types in the groups
     */
    public static function keysOfGroups(array $groups)
    {
        $keys = [];
        foreach (self::getAll() as $key => $type) {
            if (in_array($type->getGroup(), $groups, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
