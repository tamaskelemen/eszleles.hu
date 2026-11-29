<?php

use yii\helpers\Html;
use yii\helpers\Url;

/* @var $imageId int|null */
/* @var $previews string[] */
/* @var $observations array[] Science::observationsOfImages() */

$observation = $observations[$imageId] ?? null;
?>
<?php if ($imageId === null) { ?>
    <span class="text-muted">–</span>
<?php } else { ?>
    <a href="<?= Url::to(['/science/image', 'id' => $imageId]) ?>" class="science-image">
        <?php if (isset($previews[$imageId])) { ?>
            <img src="<?= Html::encode($previews[$imageId]) ?>" alt="" loading="lazy">
        <?php } ?>
        <span>
            <?= Html::encode($observation['object_name'] ?? "#$imageId") ?>
            <?php if ($observation && $observation['deleted_at']) { ?>
                <span class="badge badge-dark">törölt</span>
            <?php } ?>
            <?php if ($observation) { ?>
                <small class="d-block text-muted"><?= Html::encode($observation['observer']) ?> · kép #<?= $imageId ?></small>
            <?php } ?>
        </span>
    </a>
<?php } ?>
