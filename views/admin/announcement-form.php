<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $post app\models\Post an announcement */

$this->title = $post->isNewRecord ? 'Új közlemény' : 'Közlemény: ' . $post->title;
?>
<div class="admin-announcement container pt-4">
    <p><?= Html::a('← Vissza a listához', ['/admin/announcements']) ?></p>

    <h1><?= Html::encode($this->title) ?></h1>

    <?php if ($post->isNewRecord) { ?>
        <p class="text-muted">A közzétételkor minden tag értesítést kap róla.</p>
    <?php } ?>

    <div class="row">
        <div class="col-lg-8 col-12">
            <?= $this->render('//post/_form', [
                'post' => $post,
                'cancelUrl' => $post->isNewRecord ? ['/admin/announcements'] : $post->getUrl(),
            ]) ?>
        </div>
    </div>
</div>
