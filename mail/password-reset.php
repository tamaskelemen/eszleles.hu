<?php
use yii\helpers\Url;

/* @var $this \yii\web\View */
/** @var $params array token */

$this->title = 'Új jelszó beállítása';
$this->params['preheader'] = 'Itt állíthatsz be új jelszót a fiókodhoz.';
$url = Url::toRoute(['/site/new-password', 'token' => $params['token']], true);
?>
<h1 style="margin:0 0 18px; font-size:22px; line-height:1.3; color:#0f1517;">Kedves Észlelő!</h1>

<p style="margin:0;">
    Új jelszót kértél az Észlelés.hu-n. Kattints a gombra, és állítsd be az újat:
</p>

<?= $this->render('_button', ['label' => 'Új jelszó beállítása', 'url' => $url]) ?>

<p style="margin:0; font-size:14px; color:#4a5759;">
    A link egy óráig érvényes. Ha nem te kérted, hagyd figyelmen kívül ezt a levelet: a jelszavad nem változik.
</p>
