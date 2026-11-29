<?php

use app\models\science\PlateSolution;
use yii\helpers\Html;

/* @var $solution PlateSolution|null */

if ($solution === null || $solution->hint_sky_object_id === null) { ?>
    <span class="text-muted" title="Nincs azonosított objektum">–</span>
<?php } else {
    $name = $solution->hintSkyObject ? $solution->hintSkyObject->name : '#' . $solution->hint_sky_object_id;
    if ($solution->hint_in_field === true) { ?>
        <span class="text-success" title="Az objektum a képen van, <?= round($solution->hint_offset, 1) ?>′ a középponttól">✓ <?= Html::encode($name) ?></span>
    <?php } elseif ($solution->hint_in_field === false) { ?>
        <span class="text-danger" title="Az objektum nincs a képen: rossz azonosítás vagy rossz megoldás">✗ <?= Html::encode($name) ?>
            <small>(<?= PlateSolution::formatAngle($solution->hint_offset / 60) ?>)</small></span>
    <?php } else { ?>
        <span class="text-muted"><?= Html::encode($name) ?></span>
    <?php }
} ?>
