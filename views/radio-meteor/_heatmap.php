<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $url string the data action of the station */
/* @var $first string the first day with data, YYYY-MM-DD */
/* @var $last string the last day with data, YYYY-MM-DD */
?>
<div class="radio-heatmap" data-url="<?= Html::encode($url) ?>"
     data-first="<?= Html::encode($first) ?>" data-last="<?= Html::encode($last) ?>">
    <div class="radio-heatmap__toolbar">
        <div class="btn-group btn-group-sm" role="group" aria-label="Nagyítás">
            <button type="button" class="btn btn-outline-secondary" data-zoom="out" aria-label="Kicsinyítés">−</button>
            <button type="button" class="btn btn-outline-secondary" data-zoom="in" aria-label="Nagyítás">+</button>
        </div>
        <div class="btn-group btn-group-sm" role="group" aria-label="Időszak">
            <button type="button" class="btn btn-outline-secondary" data-range="7">7 nap</button>
            <button type="button" class="btn btn-outline-secondary" data-range="30">30 nap</button>
            <button type="button" class="btn btn-outline-secondary" data-range="365">1 év</button>
            <button type="button" class="btn btn-outline-secondary" data-range="all">Mind</button>
        </div>
        <label class="radio-heatmap__scale">
            <input type="checkbox" data-scale-visible checked> Színskála a látható napokhoz
        </label>
        <span class="radio-heatmap__status" aria-live="polite"></span>
    </div>
    <div class="radio-heatmap__plot">
        <canvas role="img" aria-label="Óránkénti meteorszámok hőtérképe"></canvas>
        <div class="radio-heatmap__tip" hidden></div>
    </div>
    <div class="radio-heatmap__legend">
        <span data-legend-min></span>
        <span class="radio-heatmap__ramp"></span>
        <span data-legend-max></span>
        <span class="radio-heatmap__zero"></span> 0
        <span class="radio-heatmap__missing"></span> nincs adat
        <span class="radio-heatmap__bar"></span> napi összeg
        <span class="radio-heatmap__bar radio-heatmap__bar--partial"></span> hiányos nap
    </div>
    <p class="radio-heatmap__hint text-muted">
        Görgetéssel nagyíthatsz, húzással lapozhatsz az időben (érintőképernyőn két ujjal nagyíthatsz).
    </p>
</div>
