<?php

use yii\helpers\Html;
use yii\helpers\Url;

/* @var $imageId int|null */
/* @var $previews string[] */
/* @var $observations array[] Science::observationsOfImages() */
/* @var $job app\models\science\Job|null the job of the row (a FITS job has no image) */

$observation = $observations[$imageId] ?? null;
?>
<?php if ($imageId === null && isset($job) && $job->fits_file_id) { ?>
    <?php $fitsFile = $job->fitsFile; ?>
    <?= $fitsFile
        ? Html::a('FITS: ' . Html::encode(mb_strimwidth($fitsFile->original_name, 0, 40, '…')), ['/variable-star/view', 'id' => $fitsFile->upload_id])
        : '<span class="text-muted">FITS (törölt feltöltés)</span>' ?>
<?php } elseif ($imageId === null) { ?>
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
