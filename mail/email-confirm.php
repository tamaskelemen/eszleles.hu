<?php
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this \yii\web\View */
/** @var $params array name, token, expireDays */

$this->title = 'Erősítsd meg az email címed';
$this->params['preheader'] = 'Egy kattintás, és kész a regisztrációd.';
$url = Url::toRoute(['/site/confirm-email', 'token' => $params['token']], true);
?>
<h1 style="margin:0 0 18px; font-size:22px; line-height:1.3; color:#0f1517;">Kedves <?= Html::encode($params['name']) ?>!</h1>

<p style="margin:0 0 14px;">
    Köszönjük, hogy regisztráltál az Észlelés.hu-ra, a Vega Csillagászati Egyesület észlelésmegosztó oldalára.
</p>
<p style="margin:0;">
    A regisztráció befejezéséhez erősítsd meg az email címed:
</p>

<?= $this->render('_button', ['label' => 'Email cím megerősítése', 'url' => $url]) ?>

<p style="margin:0 0 14px; font-size:14px; color:#4a5759;">
    A link <?= (int)$params['expireDays'] ?> napig érvényes. Ha lejárt, a belépésnél kérhetsz újat.
</p>
<p style="margin:0; font-size:14px; color:#4a5759;">
    Ha nem te regisztráltál, nyugodtan hagyd figyelmen kívül ezt a levelet: a fiók megerősítés nélkül nem használható.
</p>
