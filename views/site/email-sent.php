<?php

/* @var $this yii\web\View */
/* @var $user app\models\User */

use yii\helpers\Html;

$this->registerMetaTag([
    'name' => 'robots',
    'content' => 'noindex,nofollow']);

$this->title = 'Erősítsd meg az email címed';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="site-email-sent container container-narrow">
    <h1><?= Html::encode($this->title) ?></h1>

    <div class="panel">
        <div>
            <p>
                Küldtünk egy levelet a(z) <strong><?= Html::encode($user->email) ?></strong> címre.
                Kattints a benne lévő linkre, és már be is léptél.
            </p>
            <p>
                Nem jött meg? Várj pár percet, és nézd meg a spam vagy a promóciók mappát is.
                Ha akkor sincs ott, kérj újat:
            </p>

            <?= Html::beginForm(['/site/email-resend'], 'post') ?>
                <?= Html::submitButton('Küldd el újra', ['class' => 'btn btn-primary']) ?>
            <?= Html::endForm() ?>

            <p class="mt-3 mb-0 text-muted">
                Elírtad a címet? <?= Html::a('Regisztrálj újra', ['/site/signup']) ?> a helyes címmel.
            </p>
        </div>
    </div>
</div>
