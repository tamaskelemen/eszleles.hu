<?php
namespace app\components;

use Yii;

/**
 * Sends the emails of mail/, in the layout mail/layouts/html.php. If mail/text/<view>.php exists, it is the plain text
 * version, which helps the email get past the spam filters.
 */
class Email
{
    /**
     * @param string|array $to
     * @param string $subject
     * @param string $message the view in mail/
     * @param array $params
     * @return bool
     */
    public static function send($to, $subject, $message, array $params = [])
    {
        if (YII_ENV === 'dev') {
            $to = 'tamaskelemen.kt@gmail.com';
        }

        $view = file_exists(Yii::getAlias("@app/mail/text/{$message}.php"))
            ? ['html' => $message, 'text' => "text/{$message}"]
            : $message;

        return Yii::$app->mailer->compose($view, ['params' => $params])
            ->setFrom([Yii::$app->params['senderEmail'] => Yii::$app->params['senderName']])
            ->setTo($to)
            ->setSubject($subject . " - Észlelés.hu")
            ->send();
    }
}
