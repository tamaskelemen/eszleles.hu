<?php

$params = [
    'adminEmail' => 'tamaskelemen.kt@gmail.com',
    'senderEmail' => 'info@eszleles.hu',
    'senderName' => 'Észlelés.hu csapata',
    'bsVersion' => '4.x',
    'user.passwordResetTokenExpire' => 3600,
    // the link of the confirmation email, see EmailConfirmation
    'user.emailConfirmTokenExpire' => 3600 * 24 * 3,
    'homeUrl' => 'https://eszleles.hu',
    // built but hidden parts of the site, see components/Features.php
    'features' => [
        // "Észlelési tervek": hidden for now, the tables and the code stay, see README-eszlelesi-tervek.md
        'observingPlans' => false,
        // "Hírek": released 2026-11-29; only admins see it while it is false, see README-hirek.md
        'news' => true,
        // the new deep sky uploads are queued for plate solving, see README-tudomany.md; the admin area works without it
        'science' => true,
    ],

];

// local overrides (gitignored), e.g. switching on a feature on the developer's machine; template in sample/params_local.php
$local = __DIR__ . '/params_local.php';

return is_file($local) ? \yii\helpers\ArrayHelper::merge($params, require $local) : $params;
