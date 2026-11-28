<?php

use yii\helpers\Html;

/**
 * An announcement on the home page: title, time, the beginning of the text and the image, without the author.
 */

/* @var $this yii\web\View */
/* @var $post app\models\Post */

$url = $post->getUrl();
?>
<article id="kozlemeny-<?= $post->id ?>">
    <h3><?= Html::a(Html::encode($post->title), $url) ?></h3>
    <p class="news__date"><?= Yii::$app->formatter->asTimeAgo($post->created_at) ?></p>

    <div class="post-body"><?= $post->getExcerpt() ?></div>

    <?php if ($post->image_path) { ?>
        <a class="news__image" href="<?= Html::encode($url) ?>" tabindex="-1">
            <?= Html::img($post->image_path, [
                'alt' => $post->title,
                'width' => $post->image_width,
                'height' => $post->image_height,
                'loading' => 'lazy',
            ]) ?>
        </a>
    <?php } ?>

    <?php if ($post->isLong()) { ?>
        <?= Html::a('Tovább olvasom', $url, ['class' => 'btn btn-outline news__toggle']) ?>
    <?php } ?>
</article>
