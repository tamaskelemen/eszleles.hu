<?php

namespace app\commands;

use app\components\Email;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Sends the emails of mail/ with sample data, to check how they look in a real mailbox.
 */
class MailController extends Controller
{
    /**
     * Sends every email to the address, with dummy links (they lead nowhere).
     *
     * @param string $to
     * @return int
     */
    public function actionTest($to)
    {
        // the console has no request to make the absolute links from
        $urlManager = Yii::$app->urlManager;
        $urlManager->enablePrettyUrl = true;
        $urlManager->showScriptName = false;
        $urlManager->setHostInfo(Yii::$app->params['homeUrl']);
        $urlManager->setBaseUrl('');
        $urlManager->setScriptUrl('/index.php');
        $urlManager->addRules(require Yii::getAlias('@app/config/url_rules.php'));

        $emails = [
            ['Erősítsd meg az email címed', 'email-confirm', ['name' => 'Teszt Elek', 'token' => 'teszt_' . time(), 'expireDays' => 3]],
            ['Elfelejtett jelszó', 'password-reset', ['token' => 'teszt_' . time()]],
            ['Elindult az eszleles.hu!', 'starters', []],
        ];

        $result = ExitCode::OK;
        foreach ($emails as [$subject, $view, $params]) {
            $isSent = Email::send($to, "[TESZT] {$subject}", $view, $params);
            echo ($isSent ? 'elküldve: ' : 'HIBA: ') . $view . PHP_EOL;
            if (!$isSent) {
                $result = ExitCode::UNSPECIFIED_ERROR;
            }
        }

        return $result;
    }
}
