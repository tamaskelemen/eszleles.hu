<?php

use app\models\science\Analysis;
use yii\helpers\Html;
use yii\helpers\Json;

/* @var $this yii\web\View */
/* @var $analysis Analysis */
/* @var $image string the path of the picture under the layers */

// the layers, drawn by web/js/galaxy-viewer.js from the overlays of the worker; on by default or not
$layers = [
    'mask' => ['Galaxis maszk', true, 'A referencia-izofóta által határolt terület'],
    'contours' => ['Izofóták', false, 'A 2σ-tól felfelé mért kontúrok (minden harmadik szint)'],
    'ellipse' => ['Ellipszis és tengelyek', true, 'Az azonos területű és momentumú ellipszis, a nagy- és a kistengely'],
    'center' => ['Középpont', true, 'A mag fénnyel súlyozott középpontja'],
    'catalog' => ['Katalógus', false, 'A katalógus (OpenNGC) ellipszise és pozíciója'],
    'stars' => ['Mért csillagok', false, 'A csillagok, amelyekre a FWHM-et illesztettük (a kör sugara a FWHM)'],
    'sources' => ['Észlelt források', false, 'Az 5σ felett észlelt pontforrások'],
    'neighbors' => ['Leválasztott galaxisok', true, 'Az összeolvadó szomszédok, amelyeket le kellett választani'],
];
?>
<div class="gm-viewer" data-config="<?= Html::encode(Json::encode([
    'image' => $image,
    'overlays' => $analysis->overlays,
    'region' => $analysis->region,
])) ?>">
    <div class="gm-viewer__toolbar">
        <div class="btn-group btn-group-sm" role="group" aria-label="Nagyítás">
            <button type="button" class="btn btn-outline-light" data-view="galaxy">Galaxis</button>
            <button type="button" class="btn btn-outline-light" data-view="region">Kivágás</button>
            <button type="button" class="btn btn-outline-light" data-view="full">Teljes kép</button>
        </div>
        <span class="gm-viewer__hint">görgetés: nagyítás · húzás: mozgatás</span>
    </div>
    <div class="gm-viewer__stage">
        <svg class="gm-viewer__svg" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="A kép a mérés rétegeivel"></svg>
    </div>
    <div class="gm-viewer__layers">
        <label class="gm-viewer__layer" title="A feltöltött kép">
            <input type="checkbox" data-layer="image" checked> Eredeti kép
        </label>
        <?php foreach ($layers as $key => [$label, $on, $help]) { ?>
            <label class="gm-viewer__layer gm-viewer__layer--<?= $key ?>" title="<?= Html::encode($help) ?>">
                <input type="checkbox" data-layer="<?= $key ?>" <?= $on ? 'checked' : '' ?>> <?= Html::encode($label) ?>
            </label>
        <?php } ?>
    </div>
</div>
