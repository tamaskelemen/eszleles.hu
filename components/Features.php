<?php
namespace app\components;

use Yii;

/**
 * Feature flags: parts of the site that are built but not shown yet. They are switched in `features` of
 * config/params.php.
 */
class Features
{
    /** User-made observing plans ("Észlelési tervek"), see README-eszlelesi-tervek.md */
    const OBSERVING_PLANS = 'observingPlans';

    /** The news feed ("Hírek"), moderators and admins see it while it is off, see README-hirek.md */
    const NEWS = 'news';

    /** Queueing the new uploads for the citizen science pipeline (plate solving), see README-tudomany.md */
    const SCIENCE = 'science';

    /**
     * @param string $feature one of the constants
     * @return bool
     */
    public static function isEnabled(string $feature)
    {
        return !empty(Yii::$app->params['features'][$feature]);
    }

    /**
     * For a feature that moderators and admins can try out before it is switched on.
     *
     * @param string $feature one of the constants
     * @return bool whether the visitor can see it: it is switched on, or the visitor is a moderator or an admin
     */
    public static function isVisible(string $feature)
    {
        if (self::isEnabled($feature)) {
            return true;
        }

        $user = Yii::$app->user->getIdentity();

        return $user !== null && $user->isModerator();
    }
}
