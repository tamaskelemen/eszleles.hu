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
     * The filters of the left column of Hírek, indexed by their URL slug (`/hirek?szuro=eszlelesek,blog`). Several
     * can be on at once; none means everything. The personal comment items go with the filter of what they are on.
     *
     * @return array[] ['label' => string, 'icon' => Font Awesome name, 'types' => NewsType keys]
     */
    public static function getFilters()
    {
        return [
            'eszlelesek' => [
                'label' => 'Észlelések',
                'icon' => 'camera',
                'types' => [types\ObservationUpload::KEY, types\ObservationComment::KEY],
            ],
            'egi-esemenyek' => [
                'label' => 'Égi események',
                'icon' => 'moon-o',
                'types' => [types\MoonPhase::KEY, types\SkyEventWarning::KEY, types\SkyEventNow::KEY],
            ],
            'kozlemenyek' => [
                'label' => 'Közlemények',
                'icon' => 'bullhorn',
                'types' => [types\Announcement::KEY],
            ],
            'blog' => [
                'label' => 'Blog',
                'icon' => 'pencil',
                'types' => [types\BlogPost::KEY, types\PostComment::KEY],
            ],
            'uj-tagok' => [
                'label' => 'Új tagok',
                'icon' => 'user-plus',
                'types' => [types\NewMember::KEY],
            ],
            'jelvenyek' => [
                'label' => 'Jelvények',
                'icon' => 'trophy',
                'types' => [types\BadgeEarned::KEY],
            ],
        ];
    }

    /**
     * @param string|string[]|null $value the `szuro` query parameter: slugs separated by commas
     * @return string[] the known slugs in it, in the order of getFilters()
     */
    public static function parseFilters($value)
    {
        if (is_array($value)) {
            $value = implode(',', array_filter($value, 'is_string'));
        }
        $asked = is_string($value) ? explode(',', $value) : [];

        return array_values(array_intersect(array_keys(self::getFilters()), $asked));
    }

    /**
     * @param string[] $slugs filters from parseFilters()
     * @return string[] keys of the types they show
     */
    public static function keysOfFilters(array $slugs)
    {
        $filters = self::getFilters();
        $keys = [];
        foreach ($slugs as $slug) {
            $keys = array_merge($keys, $filters[$slug]['types'] ?? []);
        }

        return array_values(array_unique($keys));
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
