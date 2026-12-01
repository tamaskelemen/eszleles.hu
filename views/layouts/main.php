<?php

/* @var $this \yii\web\View */
/* @var $content string */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\Breadcrumbs;
use app\assets\AppAsset;
use app\assets\BootstrapAsset;
use app\assets\FontAwesomeAsset;
use app\models\Observe;
use app\components\Astro;
use app\components\Features;
use app\components\discoveries\Discoveries;
use app\components\recommender\Context;

FontAwesomeAsset::register($this);
AppAsset::register($this);

$route = Yii::$app->controller->route;

$isBrowsing = in_array($route, ['observe/index', 'observe/search']);
foreach (Observe::getAllTypes() as $type => $label) {
    $isBrowsing = $isBrowsing || $route === "{$type}/index";
}

// the night at the location of the user, Budapest for guests and when it is not given
$place = Yii::$app->user->isGuest ? null : Yii::$app->user->identity->getLocation();
$place = $place ?? Context::DEFAULT_PLACE;
$sunTimes = [
    'night' => Astro::night($place['latitude'], $place['longitude']),
    'placeName' => $place['name'] ?: 'saját helyszín',
];
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="<?= Yii::$app->language ?>">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta property="og:title" content="<?= Html::encode($this->title)?>" />
    <meta property="og:author" content="Vega Csillagászati Egyesület" />
    <meta property="og:site_name" content="VCSE Észlelések" />

    <link rel="shortcut icon" href="/favicon_48x48.png?v=2" sizes="48x48" type="image/png" />
    <link rel="icon" href="/favicon_32x32.png?v=2" sizes="32x32" type="image/png" />
    <link rel="icon" href="/favicon_16x16.png?v=2" sizes="16x16" type="image/png" />
    <link rel="icon" href="/favicon.ico?v=2" type="image/x-icon">

    <?php $this->registerMetaTag([
            'name' => 'description',
            'content' => 'Csillagászati megfigyelések, amatőrcsillagász észlelések online gyűjtőhelye. ']) ?>
    <?php if (!isset($this->metaTags['og:type'])) {
        $this->registerMetaTag(['property' => 'og:type', 'content' => 'website'], 'og:type');
    } ?>
    <?php // the defaults of the shared links, the pages may set their own
    if (!isset($this->metaTags['og:url'])) {
        $this->registerMetaTag(['property' => 'og:url', 'content' => Url::canonical()], 'og:url');
    }
    if (!isset($this->metaTags['og:image'])) {
        $this->registerMetaTag(['property' => 'og:image', 'content' => Url::to('/pictures/eszleloret-og.jpg', true)], 'og:image');
    }
    if (!isset($this->metaTags['og:description'])) {
        $this->registerMetaTag([
            'property' => 'og:description',
            'content' => 'Csillagászati megfigyelések, amatőrcsillagász észlelések online gyűjtőhelye.',
        ], 'og:description');
    }
    if (!isset($this->metaTags['twitter:card'])) {
        $this->registerMetaTag(['name' => 'twitter:card', 'content' => 'summary_large_image'], 'twitter:card');
    } ?>
    <?php $this->registerCsrfMetaTags() ?>
    <title><?= Html::encode($this->title) ?></title>
    <script>
        try {
            if (localStorage.getItem('night-mode') === '1') {
                document.documentElement.setAttribute('data-night', '');
            }
        } catch (e) {}
    </script>
    <?php $this->head() ?>

    <?php if (YII_ENV != 'dev') { ?>
    <!-- Google Analytics, loaded only after the visitor accepted the cookies (web/js/cookie-consent.js) -->
    <script>
        window.GA_ID = 'G-60MRD9RYES';
        window.loadAnalytics = function () {
            if (window.analyticsLoaded) {
                return;
            }
            window.analyticsLoaded = true;
            window['ga-disable-' + window.GA_ID] = false;

            var script = document.createElement('script');
            script.async = true;
            script.src = 'https://www.googletagmanager.com/gtag/js?id=' + window.GA_ID;
            document.head.appendChild(script);

            window.dataLayer = window.dataLayer || [];
            window.gtag = function () { dataLayer.push(arguments); };
            gtag('js', new Date());
            gtag('config', window.GA_ID);
        };
        try {
            if (localStorage.getItem('cookie-consent') === 'granted') {
                window.loadAnalytics();
            }
        } catch (e) {}
    </script>
    <?php } ?>
</head>
<body>
<?php $this->beginBody() ?>

<a class="skip-link" href="#tartalom">Ugrás a tartalomra</a>

<?= $this->render('//_common-items/_topBar', $sunTimes) ?>

<nav class="navbar navbar-dark navbar-expand-lg sticky-top" aria-label="Főmenü">
    <div class="container">
        <a class="navbar-brand" href="<?= Url::toRoute('/') ?>">
            <img class="brand-logo" src="/brand-logo.png" alt="VCSE logo" >
            Észlelés.hu
        </a>

        <?php if (!Yii::$app->user->isGuest) { ?>
            <?= $this->render('//_common-items/_notificationBell') ?>
        <?php } ?>

        <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#navbarText" aria-controls="navbarText" aria-expanded="false" aria-label="Menü megnyitása">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarText">
            <ul class="navbar-nav mr-auto">
                <li class="nav-item <?= $isBrowsing ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/observe/index') ?>">Böngészés</a>
                </li>

                <?php if (Features::isVisible(Features::NEWS)) { ?>
                    <li class="nav-item <?= in_array($route, ['news/index']) ? 'active' : '' ?>">
                        <a class="nav-link" href="<?= Url::toRoute('/news/index')?>">Hírek<?= Features::isEnabled(Features::NEWS) ? '' : ' <span class="nav-beta">Teszt</span>' ?></a>
                    </li>
                <?php } ?>

                <li class="nav-item <?= in_array($route, ['sky-map/index']) ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/sky-map/index')?>">Égtérkép <span class="nav-beta">Béta</span></a>
                </li>

                <li class="nav-item <?= in_array($route, ['program/index', 'program/view', 'plan/view', 'plan/create', 'plan/update']) ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/program/index')?>">Észlelőprogram</a>
                </li>

                <?php if (Discoveries::isVisible()) { ?>
                    <li class="nav-item <?= in_array(Yii::$app->controller->id, ['discovery', 'galaxy-morphology']) ? 'active' : '' ?>">
                        <a class="nav-link" href="<?= Url::toRoute('/discovery/index')?>">Felfedezések <span class="nav-beta">Admin</span></a>
                    </li>
                <?php } ?>
            </ul>

            <ul class="navbar-nav navbar-actions">
                <li class="nav-item">
                    <button class="night-toggle" id="night-toggle" type="button" aria-pressed="false" title="Éjszakai mód: vörös fény, kíméli a sötéthez szokott szemet a távcső mellett">
                        <span class="night-toggle__lamp" aria-hidden="true"></span>
                        Éjszakai mód
                    </button>
                </li>

                <?php if (Yii::$app->user->isGuest) { ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= Url::toRoute('/site/signup') ?>">Regisztráció</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= Url::toRoute('/site/login') ?>">Belépés</a>
                    </li>
                <?php } else { ?>
                    <li class="nav-item <?= in_array($route,['user/profile', 'user/index']) ? 'active' : '' ?>">
                        <a class="nav-link nav-profile" href="<?= Url::toRoute(['/user/profile', 'id' => Yii::$app->user->getId() ]) ?>" title="<?= Html::encode(Yii::$app->user->getIdentity()->email) ?>">
                            <?= Html::img(Yii::$app->user->getIdentity()->getAvatarUrl(), ['class' => 'avatar avatar--nav', 'alt' => '']) ?>
                            Profilom
                        </a>
                    </li>
                <?php } ?>

                <li class="nav-item dropdown">
                    <a class="btn btn-primary dropdown-toggle" href="#" id="uploadMenu" role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        Feltöltés
                    </a>
                    <div class="dropdown-menu dropdown-menu-right" aria-labelledby="uploadMenu">
                        <?php foreach (Observe::getAllTypes() as $type => $label) { ?>
                            <a class="dropdown-item" href="<?= Url::toRoute("/{$type}/create") ?>">
                                <?= $this->render('//_common-items/_typeIcon', ['type' => $type]) ?>
                                <?= $label ?>
                            </a>
                        <?php } ?>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</nav>

<main id="tartalom">
    <?= Breadcrumbs::widget([
        'links' => isset($this->params['breadcrumbs']) ? $this->params['breadcrumbs'] : [],
        'itemTemplate' => '<li class="breadcrumb-item">{link}</li>',
        'activeItemTemplate' => '<li class="breadcrumb-item active">{link}</li>',
        'options' => [
            'class' => 'container breadcrumb'
        ],
        'homeLink' => [
            'label' => 'Főoldal',
            'url' => '/',
        ],
    ]) ?>

    <?php
    $flashes = Yii::$app->session->getAllFlashes();
    if (!empty($flashes)) {
        foreach ($flashes as $key => $value) { ?>
            <div class="container">
                <div class="alert-<?= $key ?> alert alert-dismissible" role="alert">
                    <?php
                        foreach ($value as $row) {
                            echo Html::encode($row);
                        }
                    ?>
                    <button type="button" class="close" data-dismiss="alert"><span aria-hidden="true">×</span></button>
                </div>
            </div>
            <?php
        }
    }
    ?>

    <?= $content ?>
</main>

<footer class="footer">
    <div class="container">
        <ul class="list-unstyled">
            <li><?= Html::a('Célok', Url::toRoute("/site/about")) ?></li>
            <li><?= Html::a('Közlemények', Url::toRoute("/post/announcements")) ?></li>
            <li><?= Html::a('Gyakran ismételt kérdések', Url::toRoute("/site/faq")) ?></li>
            <li><?= Html::a('Tudástár', Url::toRoute("/knowledge/index")) ?></li>
            <li><?= Html::a('Hibabejelentő', Url::toRoute("/bug-report/create"), ['target' => '_blank']) ?></li>
            <li><?= Html::a('Adatvédelmi nyilatkozat', Url::to("/eula.pdf"), ['target' => '_blank']) ?></li>
            <li><button type="button" class="footer-link" id="cookie-settings">Süti beállítások</button></li>
        </ul>
        <div>
            &copy; <?= Html::encode(Yii::$app->name) ?> <?= date('Y') ?> - Üzemelteti a <?= Html::a('Vega Csillagászati Egyesület', 'http://vcse.hu', ['target' => '_blank']) ?>
        </div>
    </div>
</footer>

<section class="cookie-consent" id="cookie-consent" role="dialog" aria-live="polite" aria-label="Sütik" hidden>
    <div class="container">
        <p>
            Az oldal működéséhez szükséges sütiket (bejelentkezés, biztonság) mindig használjuk.
            Statisztikai célú sütiket csak a hozzájárulásoddal használunk.
            <?= Html::a('Adatvédelmi nyilatkozat', Url::to("/eula.pdf"), ['target' => '_blank']) ?>
        </p>
        <div class="cookie-consent-buttons">
            <button type="button" class="btn btn-outline-secondary" data-consent="denied">Elutasítom</button>
            <button type="button" class="btn btn-primary" data-consent="granted">Elfogadom</button>
        </div>
    </div>
</section>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
