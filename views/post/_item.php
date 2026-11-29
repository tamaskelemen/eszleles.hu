<?php

use yii\helpers\Html;
use yii\helpers\Url;

/**
 * A post in a list: on /kozlemenyek in full, on the profile the beginning only.
 */

/* @var $this yii\web\View */
/* @var $post app\models\Post */
/* @var $isFull bool */

$url = $post->getUrl();
$count = $post->getCommentCount();
?>
<article class="post-card">
    <?= $this->render('_byline', ['post' => $post]) ?>

    <h2 class="post-card__title"><?= Html::a(Html::encode($post->title), $url) ?></h2>

    <?php if ($post->image_path) { ?>
        <a class="post-card__image" href="<?= Html::encode($url) ?>" tabindex="-1">
            <?= Html::img($post->image_path, [
                'alt' => $post->title,
                'width' => $post->image_width,
                'height' => $post->image_height,
                'loading' => 'lazy',
            ]) ?>
        </a>
    <?php } ?>

    <div class="post-body"><?= $isFull ? $post->body : $post->getExcerpt() ?></div>

    <footer class="post-card__footer">
        <?php if (!$isFull && $post->isLong()) { ?>
            <?= Html::a('Tovább olvasom', $url, ['class' => 'btn btn-outline']) ?>
        <?php } ?>
        <?= $this->render('//_common-items/_like', ['target' => $post]) ?>
        <?= Html::a(
            '<i class="fa fa-comment-o" aria-hidden="true"></i> ' . ($count ? $count . ' hozzászólás' : 'Hozzászólok'),
            $url . '#hozzaszolasok',
            ['class' => 'post-card__comments']
        ) ?>
        <?php if ($isFull) { ?>
            <?= $this->render('//_common-items/_share', [
                'url' => Url::to($url, true),
                'title' => $post->title,
                'text' => $post->getKindName() . ' az Észlelés.hu-n',
            ]) ?>
        <?php } ?>
    </footer>
</article>
