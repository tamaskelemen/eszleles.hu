<?php
use yii\helpers\Url;

/** @var $params array token */
?>
Kedves Észlelő!

Új jelszót kértél az Észlelés.hu-n. Ezen a linken állíthatod be az újat:
<?= Url::toRoute(['/site/new-password', 'token' => $params['token']], true) ?>


A link egy óráig érvényes. Ha nem te kérted, hagyd figyelmen kívül ezt a levelet: a jelszavad nem változik.
