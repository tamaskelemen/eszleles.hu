<?php

use yii\helpers\Html;

/* @var $result string|null solved / failed / skipped */

$labels = [
    'solved' => ['Megoldva', 'success'],
    'failed' => ['Nem sikerült', 'warning'],
    'skipped' => ['Kihagyva', 'light'],
];
[$label, $class] = $labels[$result] ?? [$result, 'secondary'];
?>
<span class="badge badge-pill border border-<?= $class ?> text-<?= $class === 'light' ? 'muted' : $class ?>"><?= Html::encode($label) ?></span>
