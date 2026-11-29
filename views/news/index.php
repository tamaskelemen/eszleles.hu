<?php

use app\components\Features;
use app\widgets\InfiniteList;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $source app\components\feed\NewsSource */
/* @var $filters string[] slugs of the filters that are on */
/* @var $list array|null config of the InfiniteList, null for guests */
/* @var $guestItems app\models\NewsItem[]|null the few items a guest sees */
/* @var $guestHasMore bool|null whether there is more than a guest sees */

$this->title = 'Hírek';

if (isset($list)) {
    $this->registerJsFile('/js/feed-comments.js?v=' . filemtime(Yii::getAlias('@webroot/js/feed-comments.js')), ['depends' => 'app\assets\AppAsset']);
}
?>
<div class="container news-page">
    <h1 class="sr-only"><?= Html::encode($this->title) ?></h1>

    <div class="news-layout">
        <aside class="news-layout__side">
            <?= $this->render('_filters', ['filters' => $filters, 'disabled' => Yii::$app->user->isGuest]) ?>
        </aside>

        <div class="news-layout__main">
            <p class="skymap-lead">
                Mi történik a közösségben és az égen: új észlelések, új tagok, közlemények és a közelgő égi események.
            </p>

            <?php if (!Features::isEnabled(Features::NEWS)) { ?>
                <p class="alert alert-info">Teszt: a Hírek oldalt még csak az adminok látják.</p>
            <?php } ?>

            <?php if (isset($list)) { ?>
                <?= InfiniteList::widget($list) ?>
            <?php } else { ?>
                <div class="news-teaser <?= $guestHasMore ? 'news-teaser--more' : '' ?>">
                    <div class="news-feed">
                        <?php foreach ($guestItems as $item) { ?>
                            <div class="news-feed__item"><?= $source->renderItem($this, $item) ?></div>
                        <?php } ?>
                    </div>
                    <?php if (!$guestItems) { ?>
                        <p class="infinite__empty">Még nincs hír.</p>
                    <?php } ?>
                </div>

                <div class="news-cta news-teaser__cta">
                    <span class="news-cta__icon" aria-hidden="true"><i class="fa fa-rocket"></i></span>
                    <div class="news-cta__body">
                        <h2 class="news-cta__title">Lépj be, hogy lásd az összes hírt!</h2>
                        <p class="news-cta__text">
                            Maradj naprakész az égbolt eseményeivel, pörgesd végig az összes csillagászat észlelést, és kérdezz bátran a közösségtől!
                        </p>
                        <div class="news-cta__actions">
                            <?= Html::a('Belépés', ['/site/login'], ['class' => 'btn btn-primary btn-lg']) ?>
                            <?= Html::a('Regisztráció', ['/site/signup'], ['class' => 'btn btn-outline-secondary btn-lg']) ?>
                        </div>
                    </div>
                </div>
            <?php } ?>
        </div>
    </div>
</div>
