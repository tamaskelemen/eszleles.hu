<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $post app\models\Post a blog */

$this->title = $post->isNewRecord ? 'Blog írása' : 'Blog módosítása';
?>
<div class="post-edit container">
    <h1><?= Html::encode($this->title) ?></h1>

    <div class="row">
        <div class="col-lg-8 col-12">
            <?= $this->render('_form', [
                'post' => $post,
                'cancelUrl' => $post->isNewRecord ? ['/user/profile', 'id' => $post->user_id, '#' => 'blog'] : $post->getUrl(),
            ]) ?>
        </div>
    </div>
</div>
