<?php

use app\components\Features;
use app\widgets\InfiniteList;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $source app\components\feed\NewsSource */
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

        <div class="badges__card program-cta news-teaser__cta">
            <p>
                <b>Jelentkezz be, hogy lásd a közösség összes hírét!</b>
                Tagként végiggörgetheted az összes észlelést, közleményt és égi eseményt.
            </p>
            <?= Html::a('Belépés', ['/site/login'], ['class' => 'btn btn-primary']) ?>
            <?= Html::a('Regisztráció', ['/site/signup'], ['class' => 'btn btn-outline-secondary']) ?>
        </div>
    <?php } ?>
</div>
