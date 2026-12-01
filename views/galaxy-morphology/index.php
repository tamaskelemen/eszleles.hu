<?php

use app\components\discoveries\galaxy\GalaxyMorphology;
use app\models\SkyObject;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $rows array[] sky_object_id, images, best_score, best_id (analysis) */
/* @var $objects SkyObject[] by id */
/* @var $pictures string[] the cut-out of the galaxy from its best image, by analysis id */
/* @var $pending int waiting or running measurements */

$topic = new GalaxyMorphology();
$this->title = $topic->getTitle() . ' – Felfedezések';
$this->params['breadcrumbs'][] = ['label' => 'Felfedezések', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = $topic->getTitle();
?>
<div class="container discoveries pt-2 pb-5">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1><?= Html::encode($topic->getTitle()) ?></h1>
        <?= Html::beginForm(['/galaxy-morphology/enqueue'], 'post') ?>
        <button class="btn btn-sm btn-outline-secondary" type="submit"
                title="A már plate solvingolt képek galaxisai, amelyeknek még nincs mérése">Hiányzó mérések sorba</button>
        <?= Html::endForm() ?>
    </div>
    <p class="text-muted">
        <?= Html::encode($topic->getDescription()) ?>
        A mérés a plate solving után indul minden olyan galaxisra, amely a képen legalább 40 pixel nagy.
        <?php if ($pending) { ?>
            <br><strong><?= $pending ?> mérés</strong> vár feldolgozásra.
        <?php } ?>
    </p>

    <?php if (!$rows) { ?>
        <div class="alert alert-secondary">Még nincs mért galaxis.</div>
    <?php } ?>

    <div class="row">
        <?php foreach ($rows as $row) {
            $object = $objects[$row['sky_object_id']] ?? null;
            if ($object === null) {
                continue;
            } ?>
            <div class="col-6 col-md-4 col-lg-3 mb-4">
                <a class="card galaxy-card h-100" href="<?= Url::to(['/galaxy-morphology/view', 'id' => $object->id]) ?>">
                    <img class="card-img-top galaxy-card__image" src="<?= Html::encode($pictures[$row['best_id']] ?? '') ?>" alt="" loading="lazy">
                    <div class="card-body p-2">
                        <h2 class="h6 mb-1"><?= Html::encode(($object->messier ? "M {$object->messier} · " : '') . $object->name) ?></h2>
                        <?php if ($object->common_name) { ?>
                            <div class="small text-muted"><?= Html::encode($object->common_name) ?></div>
                        <?php } ?>
                        <div class="small"><?= $row['images'] ?> kép · legjobb <?= round($row['best_score']) ?> pont</div>
                    </div>
                </a>
            </div>
        <?php } ?>
    </div>
</div>
