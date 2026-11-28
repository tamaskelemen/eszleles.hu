<?php

$params = require __DIR__ . '/params.php';
$db = array_merge(
    require __DIR__ . '/db.php',
    require __DIR__ . '/db_local.php'
);

$config = [
    'id' => 'basic',
    'language' => 'hu',
    'timeZone' => 'Europe/Budapest',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'components' => [
        'request' => [
            // !!! insert a secret key in the following (if it is empty) - this is required by cookie validation
            'cookieValidationKey' => 'asdasd',
        ],
        'cache' => [
            'class' => 'yii\caching\FileCache',
        ],
        'formatter' => [
            'class' => 'app\components\Formatter',
            'defaultTimeZone' => 'Europe/Budapest',
        ],
        'user' => [
            'identityClass' => 'app\models\User',
            'enableAutoLogin' => true,
            // a deactivated account can not log in by any route (password, Google, reset or confirmation link)
            'on beforeLogin' => function (\yii\web\UserEvent $event) {
                if ($event->identity instanceof \app\models\User && $event->identity->isDeactivated()) {
                    $event->isValid = false;
                }
            },
        ],
        'authClientCollection' => [
            'class' => 'yii\authclient\Collection',
            'clients' => require __DIR__ . '/auth_clients.php',
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'mailer' => [
            'class' => 'yii\swiftmailer\Mailer',
            'transport' => require_once 'smtp.php',
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'db' => $db,
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => require_once("url_rules.php"),
        ],
    ],
    'params' => $params,
    'name' => 'VCSE Észlelések',
    'homeUrl' => YII_ENV_DEV ? 'http://' . ($_SERVER['HTTP_HOST'] ?? 'obs.test') : 'https://eszleles.hu',
    'container' => [
        'definitions' => [
            \yii\widgets\LinkPager::class => \yii\bootstrap4\LinkPager::class,
        ],
    ],
];

if (YII_ENV_DEV) {
    // configuration adjustments for 'dev' environment
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => 'yii\debug\Module',
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => 'yii\gii\Module',
        // uncomment the following to add your IP if you are not connecting from localhost.
        'allowedIPs' => ['*'],
    ];
}

return $config;
