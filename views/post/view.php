<?php

use yii\helpers\Html;
use yii\helpers\StringHelper;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $post app\models\Post */
/* @var $commentForm app\models\forms\CommentForm */
/* @var $commentData yii\data\ActiveDataProvider */

$this->title = $post->title;

$shareUrl = $post->getUrl(true);
$author = $post->user;
$shareText = $post->getKindName() . ($author !== null ? ' – ' . $author->name : '') . ' az Észlelés.hu-n';

$this->registerMetaTag(['property' => 'og:url', 'content' => $shareUrl], 'og:url');
$this->registerMetaTag(['property' => 'og:type', 'content' => 'article'], 'og:type');
$this->registerMetaTag(['property' => 'og:image', 'content' => Url::to($post->image_path ?: '/pictures/eszleloret-og.jpg', true)], 'og:image');
$this->registerMetaTag([
    'property' => 'og:description',
    'content' => StringHelper::truncate($post->getPlainText(), 200),
], 'og:description');
$this->registerMetaTag(['name' => 'description', 'content' => StringHelper::truncate($post->getPlainText(), 160)], 'description');

$visitor = Yii::$app->user->getIdentity();
?>
<article class="post-view container">
    <header class="post-view__head">
        <?php if ($post->isAnnouncement()) { ?>
            <p class="post-view__back"><?= Html::a('← Összes közlemény', ['/post/announcements']) ?></p>
        <?php } ?>

        <h1><?= Html::encode($post->title) ?></h1>

        <div class="post-view__meta">
            <?= $this->render('_byline', ['post' => $post]) ?>
            <?= $this->render('//_common-items/_share', [
                'url' => $shareUrl,
                'title' => $this->title,
                'text' => $shareText,
            ]) ?>
        </div>

        <?php if ($post->canUpdate($visitor)) { ?>
            <div class="post-view__actions">
                <?= Html::a('Módosítás', $post->isAnnouncement()
                    ? ['/admin/announcement-update', 'id' => $post->id]
                    : ['/post/update', 'id' => $post->id], ['class' => 'btn btn-outline']) ?>
                <?= Html::a('Törlés', ['/post/delete', 'id' => $post->id], [
                    'class' => 'btn btn-outline-danger',
                    'data' => ['method' => 'post', 'confirm' => 'Biztosan törlöd? A hozzászólásai is törlődnek.'],
                ]) ?>
            </div>
        <?php } ?>
    </header>

    <?php if ($post->image_path) { ?>
        <figure class="post-view__image">
            <?= Html::img($post->image_path, [
                'alt' => $post->title,
                'width' => $post->image_width,
                'height' => $post->image_height,
            ]) ?>
        </figure>
    <?php } ?>

    <div class="post-body post-view__body"><?= $post->body ?></div>

    <div class="post-view__likes"><?= $this->render('//_common-items/_like', ['target' => $post]) ?></div>

    <section class="post-view__comments" id="hozzaszolasok">
        <?= $this->render('//_common-items/_comments', [
            'commentData' => $commentData,
            'commentForm' => $commentForm,
        ]) ?>
        <?php if (Yii::$app->user->isGuest) { ?>
            <p class="text-muted">
                <?= Html::a('Jelentkezz be', ['/site/login']) ?> vagy <?= Html::a('regisztrálj', ['/site/signup']) ?>, hogy hozzászólhass.
            </p>
        <?php } ?>
    </section>
</article>
