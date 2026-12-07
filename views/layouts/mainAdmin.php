<?php

/* @var $this \yii\web\View */
/* @var $content string */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\Breadcrumbs;
use app\assets\AppAsset;
use app\assets\FontAwesomeAsset;

AppAsset::register($this);
// the icons of the editor toolbar (web/js/rich-editor.js) and the info tips
FontAwesomeAsset::register($this);
$route = Yii::$app->controller->route;
// the moderators see a part of the admin, see AdminController::MODERATOR_ACTIONS
$isAdmin = !Yii::$app->user->isGuest && Yii::$app->user->getIdentity()->isAdmin();
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="<?= Yii::$app->language ?>">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta property="og:title" content="<?= Html::encode($this->title)?>" />

    <meta name="robots" content="index, follow">
    <?php $this->registerMetaTag([
        'name' => 'description',
        'content' => 'Csillagászati megfigyelések, amatőrcsillagász észlelések online gyűjtőhelye.. ']) ?>
    <?php $this->registerCsrfMetaTags() ?>
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>
</head>
<body>
<?php $this->beginBody() ?>

<div class="wrap">
    <nav class="navbar navbar-dark navbar-expand-lg">
        <a class="navbar-brand" href="<?= Url::toRoute('/') ?>">VCSE Észlelések <span style="color: red"><?= $isAdmin ? 'ADMIN' : 'MODERÁTOR' ?></span></a>

        <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#navbarText" aria-controls="navbarText" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarText">
            <ul class="navbar-nav mr-auto">
                <li class="nav-item <?= in_array($route, ['site/index', '/']) ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/')?>">Főoldal</a>
                </li>

                <?php if ($isAdmin) { ?>
                <li class="nav-item <?= in_array($route, ['admin/index', 'admin/user']) ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/admin/index')?>">Tevékenységnapló</a>
                </li>
                <?php } ?>

                <li class="nav-item <?= in_array($route, ['admin/identification', 'admin/identify']) ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/admin/identification')?>">Azonosítás</a>
                </li>

                <?php if ($isAdmin) { ?>
                <li class="nav-item <?= $route === 'admin/recommender' ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/admin/recommender')?>">Ajánló</a>
                </li>
                <?php } ?>

                <li class="nav-item <?= strpos($route, 'admin/sky-event') === 0 ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/admin/sky-events')?>">Égi események</a>
                </li>
                <?php if ($isAdmin) { ?>
                <li class="nav-item <?= strpos($route, 'admin/announcement') === 0 ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/admin/announcements')?>">Közlemények</a>
                </li>
                <?php } ?>

                <?php if ($isAdmin) { ?>
                <li class="nav-item <?= strpos($route, 'bug-report/') === 0 ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/bug-report/index')?>">Hibajelentések</a>
                </li>

                <li class="nav-item <?= strpos($route, 'admin/radio-station') === 0 ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/admin/radio-stations')?>">Rádióállomások</a>
                </li>

                <li class="nav-item <?= strpos($route, 'science/') === 0 ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/science/index')?>">Tudomány</a>
                </li>

                <li class="nav-item <?= strpos($route, 'admin/role') === 0 ? 'active' : '' ?>">
                    <a class="nav-link" href="<?= Url::toRoute('/admin/roles')?>">Szerepkörök</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="/naplok">Naplók</a>
                </li>
                <?php } ?>

                <?php if (!Yii::$app->user->isGuest) { ?>
                    <li class="nav-item <?= in_array($route,['user/profile', 'user/index']) ? 'active' : '' ?>">
                        <a class="nav-link" href="<?= Url::toRoute(['/user/profile', 'id' => Yii::$app->user->getId() ]) ?>">Profil (<?= Html::encode(Yii::$app->user->getIdentity()->email) ?>)</a>
                    </li>
                <?php } ?>
            </ul>

            <?php if (Yii::$app->user->isGuest) { ?>
                <ul class="navbar-nav ml-auto">
                    <li class="nav-item login">
                        <a href="<?= Url::toRoute('/site/login') ?>" class="btn btn-success">
                            Belépés
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= Url::toRoute('/site/signup') ?>" class="btn btn-success">
                            Regisztráció
                        </a>
                    </li>
                </ul>

            <?php } else { ?>
                <?= Html::beginForm(['/site/logout'], 'post') ?>
                <button class="btn btn-success" type="submit">
                    Kilépés
                </button>
                <?= Html::endForm() ?>

            <?php } ?>
        </div>
    </nav>

    <div class="container-fluid">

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
    </div>
</div>

<footer class="footer text-center">
    <div>
        &copy; <?= Html::encode(Yii::$app->name) ?> <?= date('Y') ?> - Üzemelteti a <?= Html::a('Vega Csillagászati Egyesület', 'http://vcse.hu', ['target' => '_blank']) ?>
    </div>
</footer>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
