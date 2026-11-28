<?php

use app\components\Badges;
use app\models\Post;
use app\widgets\InfiniteList;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\DetailView;

/* @var $this yii\web\View */
/* @var $user app\models\User */
/* @var $observationCount int */
/* @var $previewObservation app\models\Observe|null the latest observation with an image */
/* @var $observationList array config of the InfiniteList of the observations */
/* @var $isOwn bool whether it is the profile of the visitor */
/* @var $badges array see Badges, only the earned ones on the profile of others */
/* @var $skyMapStats array|null null if there is nothing on the map */
/* @var $showsPlans bool whether the observing plans are switched on, see Features */
/* @var $plans app\models\ObservingPlan[] observing plans of the user, only the public ones for the others */
/* @var $planTotals int[] number of objects indexed by plan id */
/* @var $planDone int[] number of objects the user of the profile has observed indexed by plan id */
/* @var $postCount int number of posts the visitor may see */
/* @var $postList array config of the InfiniteList of the posts */
/* @var $activityList array|null config of the InfiniteList of the activity (Hírek items), null while Hírek is off */

$this->title = $user->name;
$this->params['breadcrumbs'][] = ['label' => 'Users', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$shareUrl = Url::to(['/user/profile', 'id' => $user->id], true);
$shareText = "{$user->name} észlelései a VCSE Észleléseken";

$this->registerMetaTag(['property' => 'og:url', 'content' => $shareUrl], 'og:url');
$this->registerMetaTag(['property' => 'og:type', 'content' => 'profile'], 'og:type');
$this->registerMetaTag([
    'property' => 'og:description',
    'content' => $user->introduction ?: $shareText,
], 'og:description');
$previewImage = $previewObservation ? $previewObservation->getImagePath() : '/pictures/eszleloret-og.jpg';
$this->registerMetaTag(['property' => 'og:image', 'content' => Url::to($previewImage, true)], 'og:image');

// the highest one of every category
$topBadges = [];

foreach ($badges as $category) {
    $earned = Badges::getEarnedLevels($category);

    if (!empty($earned)) {
        $topBadges[] = [$category, end($earned)];
    }
}

if ($activityList !== null && !Yii::$app->user->isGuest) {
    // the comment boxes of the items, as on Hírek
    $this->registerJsFile('/js/feed-comments.js?v=' . filemtime(Yii::getAlias('@webroot/js/feed-comments.js')), ['depends' => 'app\assets\AppAsset']);
}

// the tabs follow the hash (#blog, #tevekenyseg, #eszleloprogramok, or something inside a tab, e.g. #badges-program)
$this->registerJs(<<<'JS'
(function profileTabs($) {
    function showFromHash() {
        var id = decodeURIComponent(location.hash.slice(1));
        var element = id ? document.getElementById(id) : null;
        var pane = element ? $(element).closest('.profile-tabs .tab-pane') : $();
        if (!pane.length) {
            return;
        }
        $('.profile-tabs [data-toggle="tab"][href="#' + pane.attr('id') + '"]').tab('show');
        (element === pane[0] ? document.getElementById('profil-tabok') : element).scrollIntoView();
    }

    showFromHash();
    $(window).on('hashchange', showFromHash);
    $('.profile-tabs [data-toggle="tab"]').on('shown.bs.tab', function rememberTab(event) {
        history.replaceState(null, '', event.target.hash);
    });
})(jQuery);
JS
);

// the programs can be shown on the map even if nothing is observed yet
$hasMap = $skyMapStats !== null || in_array(Badges::GROUP_PROGRAM, array_column($badges, 'group'), true);
?>
<div class="user-view container">
    <header class="profile">
        <div class="profile__main">
            <?= $this->render('//_common-items/_avatar', ['user' => $user, 'size' => 'large']) ?>

            <div class="profile__body">
                <div class="profile__title">
                    <h1><?= Html::encode($this->title) ?></h1>
                    <?= $this->render('//_common-items/_share', [
                        'url' => $shareUrl,
                        'title' => $this->title,
                        'text' => $shareText,
                        'label' => 'Profil megosztása',
                    ]) ?>
                </div>

                <?php if ($user->isDeactivated()) { ?>
                    <p class="profile__meta">Ez a fiók deaktiválva van.</p>
                <?php } ?>

                <?php if ($membership = $user->getMembershipDuration()) { ?>
                    <p class="profile__meta">
                        <i class="fa fa-calendar-o" aria-hidden="true"></i>
                        <?= Html::encode($membership) ?>
                    </p>
                <?php } ?>

                <p class="profile__meta">
                    <i class="fa fa-upload" aria-hidden="true"></i>
                    <?= $observationCount ?> észlelés
                </p>

                <?php if ($user->introduction) { ?>
                    <p class="profile__intro"><?= Html::encode($user->introduction) ?></p>
                <?php } ?>

                <?= $this->render('//_common-items/_social-links', ['user' => $user]) ?>

                <?php if ($topBadges) { ?>
                    <div class="badges__list" aria-label="Legmagasabb jelvények" role="group">
                        <?php foreach ($topBadges as list($category, $level)) { ?>
                            <?= $this->render('//_common-items/_badge', ['category' => $category, 'level' => $level]) ?>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        </div>

        <?php if ($isOwn) { ?>
            <div class="profile__actions dropdown">
                <button class="btn btn-outline dropdown-toggle" type="button" id="profileSettings" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fa fa-cog" aria-hidden="true"></i>
                    Beállítások
                </button>
                <div class="dropdown-menu dropdown-menu-right" aria-labelledby="profileSettings">
                    <?= Html::a('Adatok szerkesztése', ['update', 'id' => $user->id], ['class' => 'dropdown-item']) ?>
                    <?= Html::a('Jelszó megváltoztatása', ['change-password'], ['class' => 'dropdown-item']) ?>
                    <?= Html::a($user->avatar_path ? 'Profilkép szerkesztése' : 'Profilkép feltöltése', ['avatar'], ['class' => 'dropdown-item']) ?>
                    <?= Html::a('Helyszín', ['location'], ['class' => 'dropdown-item']) ?>
                    <div class="dropdown-divider"></div>
                    <?= Html::beginForm(['/site/logout'], 'post') ?>
                    <button class="dropdown-item" type="submit">Kilépés</button>
                    <?= Html::endForm() ?>
                </div>
            </div>
        <?php } ?>
    </header>

    <?= $this->render('_badges', ['categories' => $badges, 'isOwn' => $isOwn, 'only' => Badges::GROUP_ACTIVITY]) ?>

    <div class="profile-tabs" id="profil-tabok">
        <ul class="nav nav-tabs" role="tablist">
            <li class="nav-item" role="presentation">
                <a class="nav-link active" id="eszleloprogramok-tab" data-toggle="tab" href="#eszleloprogramok" role="tab" aria-controls="eszleloprogramok" aria-selected="true">Észlelőprogramok</a>
            </li>
            <?php if ($activityList !== null) { ?>
                <li class="nav-item" role="presentation">
                    <a class="nav-link" id="tevekenyseg-tab" data-toggle="tab" href="#tevekenyseg" role="tab" aria-controls="tevekenyseg" aria-selected="false">Tevékenység</a>
                </li>
            <?php } ?>
            <li class="nav-item" role="presentation">
                <a class="nav-link" id="blog-tab" data-toggle="tab" href="#blog" role="tab" aria-controls="blog" aria-selected="false">Blog (<?= $postCount ?>)</a>
            </li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="eszleloprogramok" role="tabpanel" aria-labelledby="eszleloprogramok-tab">
                <?php if (in_array(Badges::GROUP_PROGRAM, array_column($badges, 'group'), true)) { ?>
                    <?= $this->render('_badges', ['categories' => $badges, 'isOwn' => $isOwn, 'only' => Badges::GROUP_PROGRAM, 'inTab' => true]) ?>
                <?php } else { ?>
                    <p class="profile-tabs__empty">Még nincs észlelőprogramos jelvénye. <?= Html::a('Az észlelőprogramok', ['/program/index']) ?></p>
                <?php } ?>
            </div>
            <?php if ($activityList !== null) { ?>
                <div class="tab-pane fade" id="tevekenyseg" role="tabpanel" aria-labelledby="tevekenyseg-tab">
                    <?= InfiniteList::widget($activityList) ?>
                    <?php if (Yii::$app->user->isGuest) { ?>
                        <p class="profile-tabs__empty"><?= Html::a('Lépj be', ['/site/login']) ?>, hogy lásd a teljes tevékenységet.</p>
                    <?php } ?>
                </div>
            <?php } ?>
            <div class="tab-pane fade" id="blog" role="tabpanel" aria-labelledby="blog-tab">
                <?php if ($isOwn && Post::canCreate(Yii::$app->user->getIdentity())) { ?>
                    <p><?= Html::a('<i class="fa fa-plus" aria-hidden="true"></i> Blog írása', ['/post/create'], ['class' => 'btn btn-primary']) ?></p>
                <?php } ?>
                <?= InfiniteList::widget($postList) ?>
            </div>
        </div>
    </div>

    <?php if ($showsPlans && ($plans || $isOwn)) { ?>
        <details class="profile-plans" id="tervek">
            <summary>
                <h2 class="profile__section">Észlelési tervek (<?= count($plans) ?>)</h2>
                <i class="fa fa-chevron-down" aria-hidden="true"></i>
            </summary>

            <?php if ($plans) { ?>
                <?= $this->render('//program/_plans', [
                    'plans' => $plans,
                    'totals' => $planTotals,
                    'done' => $planDone,
                    'showsOwner' => false,
                    'showsProgress' => true,
                    'showsMap' => $hasMap,
                ]) ?>
            <?php } else { ?>
                <p>Még nincs észlelési terved. Állíts össze egy listát a megfigyelni kívánt objektumokból!</p>
            <?php } ?>

            <?php if ($isOwn) { ?>
                <p><?= Html::a('<i class="fa fa-plus" aria-hidden="true"></i> Új észlelési terv', ['/plan/create'], ['class' => 'btn btn-primary']) ?></p>
            <?php } ?>
        </details>
    <?php } ?>

    <?php if ($hasMap) { ?>
        <h2 class="profile__section" id="egterkep"><a class="anchor-link" href="#egterkep">Égtérkép</a></h2>

        <p class="skymap-credit">
            A térképen a nyilvánosan azonosított mélyég-objektumok szerepelnek. Források és az összes észlelő térképe:
            <?= Html::a('Égtérkép', ['/sky-map/index']) ?>.
        </p>

        <?= $this->render('//sky-map/_map', ['gaps' => [], 'userId' => $user->id]) ?>

        <?php if ($skyMapStats !== null) { ?>
            <?= $this->render('//sky-map/_stats', ['stats' => $skyMapStats, 'isSingleObserver' => true]) ?>
        <?php } ?>
    <?php } ?>

    <h2 class="profile__section" id="eszlelesek"><a class="anchor-link" href="#eszlelesek">Észlelések (<?= $observationCount ?>)</a></h2>

    <?= InfiniteList::widget($observationList) ?>
</div>
