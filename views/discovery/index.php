<?php

use app\components\discoveries\Topic;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $topics Topic[] */

$this->title = 'Műhely';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="container discoveries pt-2 pb-5">
    <h1>Műhely</h1>
    <p class="lead discoveries-intro">
        Minden, amit a feltöltött képekből tudni lehet, és még több. A képekből nyert adatokat magunknak számoljuk, és
        sehova nem küldjük be (egyelőre).
        <span class="badge badge-secondary">Béta</span>
    </p>

    <div class="discoveries-list">
        <?php foreach ($topics as $topic) { ?>
            <a class="card discoveries-topic" href="<?= Url::to($topic->getUrl()) ?>">
                <div class="discoveries-topic__media">
                    <?php if ($topic->getImage()) { ?>
                        <img class="discoveries-topic__image" src="<?= Html::encode($topic->getImage()) ?>" alt="" loading="lazy">
                    <?php } else { ?>
                        <i class="fa <?= $topic->getIcon() ?> discoveries-topic__icon" aria-hidden="true"></i>
                    <?php } ?>
                </div>
                <div class="discoveries-topic__body">
                    <h2 class="h4 discoveries-topic__title"><?= Html::encode($topic->getTitle()) ?></h2>
                    <p class="discoveries-topic__text"><?= Html::encode($topic->getDescription()) ?></p>
                    <?php if ($topic->getSummary()) { ?>
                        <p class="text-muted small mb-0"><?= Html::encode($topic->getSummary()) ?></p>
                    <?php } ?>
                </div>
            </a>
        <?php } ?>
        <div class="card discoveries-topic discoveries-topic--soon">
            <div class="discoveries-topic__media">
                <i class="fa fa-hourglass-half discoveries-topic__icon" aria-hidden="true"></i>
            </div>
            <div class="discoveries-topic__body">
                <h2 class="h4 discoveries-topic__title text-muted">Hamarosan</h2>
                <p class="discoveries-topic__text text-muted mb-0">Új és változó objektumok (nóvák, tranziensek), fotometria.</p>
            </div>
        </div>
    </div>
</div>
