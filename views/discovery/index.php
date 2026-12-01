<?php

use app\components\discoveries\Topic;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $topics Topic[] */

$this->title = 'Felfedezések';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="container discoveries pt-2 pb-5">
    <h1>Felfedezések</h1>
    <p class="lead text-muted">
        Amit a feltöltött képekből ki lehet mérni: a plate solving után minden kép végigmegy a kutatási témák
        feldolgozásán, és a témák a különböző észlelők képeit összevetik.
        <span class="badge badge-secondary">Csak adminoknak</span>
    </p>

    <div class="row">
        <?php foreach ($topics as $topic) { ?>
            <div class="col-md-6 col-lg-4 mb-4">
                <a class="card discoveries-topic h-100" href="<?= Url::to($topic->getUrl()) ?>">
                    <?php if ($topic->getImage()) { ?>
                        <img class="card-img-top discoveries-topic__image" src="<?= Html::encode($topic->getImage()) ?>" alt="" loading="lazy">
                    <?php } ?>
                    <div class="card-body">
                        <h2 class="h4 card-title"><?php if (!$topic->getImage()) { ?><i class="fa <?= $topic->getIcon() ?>" aria-hidden="true"></i> <?php } ?><?= Html::encode($topic->getTitle()) ?></h2>
                        <p class="card-text"><?= Html::encode($topic->getDescription()) ?></p>
                        <?php if ($topic->getSummary()) { ?>
                            <p class="card-text text-muted small mb-0"><?= Html::encode($topic->getSummary()) ?></p>
                        <?php } ?>
                    </div>
                </a>
            </div>
        <?php } ?>
        <div class="col-md-6 col-lg-4 mb-4">
            <div class="card discoveries-topic discoveries-topic--soon h-100">
                <div class="card-body">
                    <h2 class="h4 card-title text-muted">Hamarosan</h2>
                    <p class="card-text text-muted">Új és változó objektumok (nóvák, tranziensek), fotometria.</p>
                </div>
            </div>
        </div>
    </div>
</div>
