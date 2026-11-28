<?php

namespace app\components;

use app\models\Activity;
use app\models\User;
use Yii;
use yii\db\Expression;

/**
 * The users registered with a password (or with an external account that gave no address) must confirm their email
 * address before they can log in: they get a link, valid for params['user.emailConfirmTokenExpire'] seconds.
 *
 * The address counts as confirmed as well if the user logs in with a password reset link, or an external account with
 * the same address is connected to the profile, since both prove the address belongs to the user.
 */
class EmailConfirmation
{
    /** a new email is not sent sooner than this after the previous one, the old link stays valid */
    const RESEND_WAIT = 300;

    /** the user who could not log in, so the confirmation email can be sent again without typing the address */
    const SESSION_KEY = 'emailConfirmUserId';

    /**
     * Makes a new link (unless the last one is fresh) and sends it.
     *
     * @param User $user
     * @return bool whether the email is sent, or a fresh one is sent already
     */
    public static function send(User $user)
    {
        if ($user->isEmailConfirmed()) {
            return false;
        }

        if (self::getTokenAge($user->email_confirm_token) < self::RESEND_WAIT) {
            return true;
        }

        $user->email_confirm_token = Yii::$app->security->generateRandomString() . '_' . time();
        if (!$user->save(false, ['email_confirm_token'])) {
            return false;
        }

        try {
            $isSent = Email::send(
                $user->email,
                'Erősítsd meg az email címed',
                'email-confirm',
                [
                    'name' => $user->name,
                    'token' => $user->email_confirm_token,
                    'expireDays' => (int)round(Yii::$app->params['user.emailConfirmTokenExpire'] / 86400),
                ]
            );
        } catch (\Exception $e) {
            Yii::error($e, __METHOD__);
            $isSent = false;
        }

        // so the next try is not held back by RESEND_WAIT
        if (!$isSent) {
            $user->email_confirm_token = null;
            $user->save(false, ['email_confirm_token']);
        }

        return $isSent;
    }

    /**
     * @param string $token
     * @return User|null the user of the link, even if it has expired
     */
    public static function findUser($token)
    {
        if (empty($token) || !is_string($token)) {
            return null;
        }

        return User::findOne(['email_confirm_token' => $token]);
    }

    /**
     * @param string $token
     * @return bool
     */
    public static function isTokenValid($token)
    {
        return self::getTokenAge($token) <= Yii::$app->params['user.emailConfirmTokenExpire'];
    }

    /**
     * Marks the address confirmed. Nothing happens if it is confirmed already.
     *
     * @param User $user
     * @param bool $welcome whether the user is welcomed in the news feed, see User::afterSave()
     * @param bool $log whether it is logged as the user's activity (false if an admin does it)
     * @return bool whether it is saved
     */
    public static function confirm(User $user, $welcome = true, $log = true)
    {
        if ($user->isEmailConfirmed()) {
            return true;
        }

        $user->welcomeOnConfirm = $welcome;

        $user->email_confirmed_at = new Expression('NOW()');
        $user->email_confirm_token = null;
        if (!$user->save(false, ['email_confirmed_at', 'email_confirm_token'])) {
            return false;
        }

        $user->refresh();
        if ($log) {
            Activity::log($user->id, Activity::TYPE_EMAIL_CONFIRM);
        }
        return true;
    }

    /**
     * @param User $user who tried to log in without a confirmed address
     */
    public static function remember(User $user)
    {
        Yii::$app->session->set(self::SESSION_KEY, $user->id);
    }

    /**
     * @return User|null see remember()
     */
    public static function getRemembered()
    {
        $id = Yii::$app->session->get(self::SESSION_KEY);

        return $id === null ? null : User::findOne($id);
    }

    public static function forget()
    {
        Yii::$app->session->remove(self::SESSION_KEY);
    }

    /**
     * @param string|null $token
     * @return int seconds since the token is made, PHP_INT_MAX if there is none
     */
    private static function getTokenAge($token)
    {
        if (empty($token) || strpos($token, '_') === false) {
            return PHP_INT_MAX;
        }

        return time() - (int)substr($token, strrpos($token, '_') + 1);
    }
}
