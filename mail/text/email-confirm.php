<?php
use yii\helpers\Url;

/** @var $params array name, token, expireDays */
?>
Kedves <?= $params['name'] ?>!

Köszönjük, hogy regisztráltál az Észlelés.hu-ra, a Vega Csillagászati Egyesület észlelésmegosztó oldalára.

A regisztráció befejezéséhez erősítsd meg az email címed ezen a linken:
<?= Url::toRoute(['/site/confirm-email', 'token' => $params['token']], true) ?>


A link <?= (int)$params['expireDays'] ?> napig érvényes. Ha lejárt, a belépésnél kérhetsz újat.

Ha nem te regisztráltál, nyugodtan hagyd figyelmen kívül ezt a levelet: a fiók megerősítés nélkül nem használható.
