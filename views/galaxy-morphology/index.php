<?php

use app\components\discoveries\Discoveries;
use app\components\discoveries\galaxy\GalaxyMorphology;
use app\models\SkyObject;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\LinkPager;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider rows: sky_object_id, images, best_score, best_id (analysis) */
/* @var $search string the searched name */
/* @var $matches string[][] the catalog numbers the search found the galaxies by, by object id */
/* @var $objects SkyObject[] by id */
/* @var $pictures string[] the cut-out of the galaxy from its best image, by analysis id */
/* @var $pending int waiting or running measurements */

$topic = new GalaxyMorphology();
$rows = $dataProvider->getModels();
$pagination = $dataProvider->getPagination();
$this->title = $topic->getTitle() . ' – Műhely';
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = $topic->getTitle();
?>
<div class="container discoveries pt-2 pb-5">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1><?= Html::encode($topic->getTitle()) ?></h1>
        <?php if (Discoveries::isAdmin()) { ?>
            <?= Html::beginForm(['/galaxy-morphology/enqueue'], 'post') ?>
            <button class="btn btn-sm btn-outline-secondary" type="submit"
                    title="A már plate solvingolt képek galaxisai, amelyeknek még nincs mérése">Hiányzó mérések sorba</button>
            <?= Html::endForm() ?>
        <?php } ?>
    </div>
    <p class="discoveries-intro">
        <?= Html::encode($topic->getDescription()) ?>
        A mérés a plate solving után indul minden olyan galaxisra, amely a képen legalább 40 pixel nagy.
        Kedvet kaptál? <a href="<?= Url::to(['/deepsky/create']) ?>">Töltsd fel a saját galaxisészlelésedet!</a>
        <?php if ($pending) { ?>
            <br><strong><?= $pending ?> mérés</strong> vár feldolgozásra.
        <?php } ?>
    </p>

    <form class="form-inline mb-3" method="get" action="<?= Url::to(['/galaxy-morphology/index']) ?>">
        <input class="form-control mr-2 mb-2" type="search" name="kereses" value="<?= Html::encode($search) ?>"
               placeholder="pl. M 31, NGC 891, UGC 1234, Andromeda" aria-label="Galaxis keresése" style="min-width: 18rem">
        <button class="btn btn-primary mr-2 mb-2" type="submit"><i class="fa fa-search" aria-hidden="true"></i> Keresés</button>
        <?php if ($search !== '') { ?>
            <a class="btn btn-link mb-2" href="<?= Url::to(['/galaxy-morphology/index']) ?>">Összes galaxis</a>
        <?php } ?>
    </form>

    <?php if (!$rows) { ?>
        <div class="alert alert-secondary">
            <?= $search === '' ? 'Még nincs mért galaxis.'
                : 'Nincs mért galaxis ezzel a névvel: <strong>' . Html::encode($search) . '</strong>' ?>
        </div>
    <?php } else { ?>
        <p class="small text-muted">
            <b><?= Yii::$app->formatter->asInteger($dataProvider->getTotalCount()) ?></b> galaxis<?= $search !== '' ? ' a keresésre' : '' ?>,
            <?= $pagination->getOffset() + 1 ?>–<?= $pagination->getOffset() + count($rows) ?> látható
        </p>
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
                        <?php $other = array_diff($matches[$object->id] ?? [], [$object->name, 'M ' . $object->messier]);
                        if ($other) { ?>
                            <div class="small"><?= Html::encode(implode(', ', array_slice($other, 0, 3))) ?></div>
                        <?php } ?>
                        <?php if ($object->common_name) { ?>
                            <div class="small text-muted"><?= Html::encode($object->common_name) ?></div>
                        <?php } ?>
                        <div class="small"><?= $row['images'] ?> kép · legjobb <?= round($row['best_score']) ?> pont</div>
                    </div>
                </a>
            </div>
        <?php } ?>
    </div>

    <?= LinkPager::widget(['pagination' => $pagination]) ?>
</div>
