<?php

use app\components\discoveries\variable\LightCurve;
use app\components\discoveries\variable\VariableStars;
use app\components\discoveries\variable\VariableTypes;
use app\models\science\VariableStar;
use app\models\science\VariableStarSearch;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\LinkPager;

/* @var $this yii\web\View */
/* @var $search VariableStarSearch */
/* @var $dataProvider yii\data\ActiveDataProvider of VariableStar with the list properties */
/* @var $uploadCount int */

$topic = new VariableStars();
$this->title = $topic->getTitle() . ' – Műhely';
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = $topic->getTitle();
$this->registerJsFile('@web/js/variable-stars.js');

$f = Yii::$app->formatter;
/** @var VariableStar[] $stars */
$stars = $dataProvider->getModels();
$pagination = $dataProvider->getPagination();
$categories = VariableStarSearch::getCategoryOptions();
$bands = VariableStarSearch::getBandOptions();
$sortKeys = VariableStarSearch::getSortKeys();
$sortOrder = $search->getSortOrder();
$sortUrl = function (string $rendezes) {
    return Url::current(['rendezes' => $rendezes === VariableStarSearch::DEFAULT_SORT ? null : $rendezes, 'oldal' => null]);
};
// a sortable column head: a click sorts by it alone, a shift-click adds it as one more condition (variable-stars.js)
$sortHead = function (string $key) use ($search, $sortKeys, $sortOrder, $sortUrl) {
    $label = Html::encode($sortKeys[$key]['label']);
    if (isset($sortOrder[$key])) {
        $dir = $sortOrder[$key];
        $label .= ' <i class="fa fa-caret-' . ($dir === SORT_DESC ? 'down' : 'up') . '" aria-hidden="true"></i>';
        if (count($sortOrder) > 1) {
            $label .= '<sup>' . (array_search($key, array_keys($sortOrder)) + 1) . '</sup>';
        }
    }
    return Html::a($label, $sortUrl($search->sortWith($key)), [
        'class' => 'vs-sort-head' . (isset($sortOrder[$key]) ? ' is-active' : ''),
        'data-add-href' => $sortUrl($search->sortWith($key, true)),
        'title' => 'Rendezés ' . mb_strtolower($sortKeys[$key]['label']) . ' szerint (Shift+kattintás: hozzáadás a rendezéshez)',
    ]);
};
?>
<div class="container discoveries pt-2 pb-5">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap">
        <h1><?= Html::encode($topic->getTitle()) ?></h1>
        <div class="d-flex flex-wrap" style="gap: .5rem">
            <a class="btn btn-outline-secondary" href="<?= Url::to(['uploads']) ?>">Feltöltések <span class="badge badge-light"><?= $uploadCount ?></span></a>
            <a class="btn btn-primary" href="<?= Url::to(['upload']) ?>"><i class="fa fa-upload" aria-hidden="true"></i> FITS feltöltése</a>
        </div>
    </div>
    <p class="discoveries-intro">
        <strong>Töltsd fel a nyers képeidet, a többiről gondoskodunk!</strong>
        A nyers (FIT) fájljaid csillagmezeje, akárhol is legyen az égbolton, tele lehet változócsillagokkal. Amikor
        megszabadulsz a képeidtől, mert valamiért nem tetszenek, azok valójában értékes adatot tartalmazhatnak! Akár
        okostávcsővel (Seestar stb.), akár más eszközzel készültek a nyers képeid, ne dobd ki őket! Egyelőre szigorú
        fájlformátum-megkötéssel, tesztüzemben indulunk. Változócsillag-méréshez csak itt tudod feltölteni a fájlokat!
        Szeretnél mindent tudni a változócsillagokról? <a href="/tudastar/2-valtozocsillagok">Kezdd itt!</a>
        <?php if (Yii::$app->user->isGuest) { ?>
            Szeretnél feltölteni? <a href="<?= Url::to(['/site/login']) ?>">Lépj be!</a>
        <?php } ?>
    </p>

    <?= Html::beginForm(['index'], 'get', ['class' => 'vs-filters']) ?>
        <?php if ($search->rendezes !== VariableStarSearch::DEFAULT_SORT) { ?>
            <?= Html::hiddenInput('rendezes', $search->rendezes) ?>
        <?php } ?>
        <div class="form-row align-items-end">
            <div class="form-group col-sm-6 col-lg-4">
                <label for="vs-nev" class="small mb-1">Név</label>
                <?= Html::textInput('nev', $search->nev, ['id' => 'vs-nev', 'class' => 'form-control form-control-sm',
                    'placeholder' => 'pl. AS Cyg', 'autocomplete' => 'off']) ?>
            </div>
            <div class="form-group col-sm-6 col-lg-3">
                <label for="vs-kategoria" class="small mb-1">Típus <?= Html::a('(magyarázat)', ['types'], ['class' => 'text-muted']) ?></label>
                <?= Html::dropDownList('kategoria', $search->kategoria, $categories,
                    ['id' => 'vs-kategoria', 'class' => 'custom-select custom-select-sm', 'prompt' => 'Mind']) ?>
            </div>
            <div class="form-group col-sm-4 col-lg-2">
                <label for="vs-sav" class="small mb-1">Sáv</label>
                <?= Html::dropDownList('sav', $search->sav, array_combine($bands, $bands) ?: [],
                    ['id' => 'vs-sav', 'class' => 'custom-select custom-select-sm', 'prompt' => 'Mind']) ?>
            </div>
            <div class="form-group col-sm-4 col-lg-2">
                <label for="vs-allapot" class="small mb-1">Mérés</label>
                <?= Html::dropDownList('allapot', $search->allapot, VariableStarSearch::getStatusLabels(),
                    ['id' => 'vs-allapot', 'class' => 'custom-select custom-select-sm']) ?>
            </div>
            <div class="form-group col-lg-1 text-nowrap">
                <button type="submit" class="btn btn-sm btn-secondary">Szűrés</button>
            </div>
        </div>
    <?= Html::endForm() ?>

    <p class="small text-muted mb-2">
        <?= $pagination->totalCount ?> csillag
        <?php if ($search->isFiltered()) { ?>
            · <?= Html::a('szűrők törlése', ['index', 'rendezes' => $search->rendezes === VariableStarSearch::DEFAULT_SORT ? null : $search->rendezes]) ?>
        <?php } ?>
    </p>

    <div class="vs-sort small mb-2">
        <span class="text-muted mr-1">Rendezés:</span>
        <?php $i = 0;
        foreach ($sortOrder as $key => $dir) { ?>
            <span class="vs-sort__chip">
                <?= Html::a(
                    (count($sortOrder) > 1 ? ++$i . '. ' : '') . Html::encode($sortKeys[$key]['label'])
                    . ' <span class="text-muted">· ' . Html::encode(VariableStarSearch::getDirectionLabel($key, $dir)) . '</span>'
                    . ' <i class="fa fa-exchange fa-rotate-90" aria-hidden="true"></i>',
                    $sortUrl($search->sortFlipped($key)), ['title' => 'Irány megfordítása']) ?>
                <?php if (count($sortOrder) > 1 || $search->rendezes !== VariableStarSearch::DEFAULT_SORT) { ?>
                    <?= Html::a('<i class="fa fa-times" aria-hidden="true"></i>', $sortUrl($search->sortWithout($key)),
                        ['class' => 'vs-sort__remove', 'title' => 'Törlés a rendezésből', 'aria-label' => $sortKeys[$key]['label'] . ' törlése a rendezésből']) ?>
                <?php } ?>
            </span>
        <?php } ?>
        <?php $rest = array_diff_key($sortKeys, $sortOrder);
        if ($rest) { ?>
            <span class="dropdown d-inline-block">
                <button class="btn btn-link btn-sm dropdown-toggle p-0 ml-1" type="button" data-toggle="dropdown"
                        aria-haspopup="true" aria-expanded="false">+ rendezés</button>
                <div class="dropdown-menu">
                    <?php foreach ($rest as $key => $sortKey) { ?>
                        <?= Html::a(Html::encode($sortKey['label']) . ' <span class="text-muted small">· '
                            . Html::encode(VariableStarSearch::getDirectionLabel($key, $sortKey['dir'])) . '</span>',
                            $sortUrl($search->sortWith($key, true)), ['class' => 'dropdown-item']) ?>
                    <?php } ?>
                </div>
            </span>
        <?php } ?>
    </div>

    <?php if (!$stars) { ?>
        <div class="alert alert-secondary">
            <?= $search->isFiltered() ? 'Nincs a szűrőknek megfelelő csillag.' : 'Még nincs mért csillag.' ?>
        </div>
    <?php } else { ?>
        <div class="vs-list mb-3">
            <div class="vs-list__head small text-muted">
                <span><?= $sortHead(VariableStarSearch::SORT_NAME) ?></span>
                <span>Típus · VSX</span>
                <span class="text-right"><?= $sortHead(VariableStarSearch::SORT_MEASUREMENTS) ?></span>
                <span class="text-right"><?= $sortHead(VariableStarSearch::SORT_PERIOD) ?></span>
                <span class="text-right">
                    <?= $sortHead(VariableStarSearch::SORT_BRIGHTNESS) ?> · <?= $sortHead(VariableStarSearch::SORT_AMPLITUDE) ?>
                </span>
            </div>
            <?php foreach ($stars as $star) { ?>
                <details class="vs-item" id="csillag-<?= $star->id ?>"
                         data-url="<?= Url::to(['star-panel', 'id' => $star->id]) ?>">
                    <summary class="vs-item__summary">
                        <span class="vs-item__name">
                            <i class="fa fa-chevron-right vs-item__chevron" aria-hidden="true"></i>
                            <strong><?= Html::encode($star->name) ?></strong>
                        </span>
                        <span class="vs-item__type small">
                            <?php $category = VariableTypes::categoryOf($star->var_type); ?>
                            <?= Html::encode(VariableTypes::getShortLabel($category)) ?><?=
                            $this->render('//_common-items/_infoTip', ['label' => 'Mit jelent: ' . VariableTypes::getLabel($category) . '?',
                                'text' => VariableTypes::getText($category)]) ?>
                            <span class="d-block text-muted">
                                <?= Html::encode($star->var_type ?: '–') ?> · <?= Html::encode($star->getRangeLabel()) ?>
                            </span>
                        </span>
                        <span class="vs-item__count text-md-right">
                            <?= (int)$star->n_values ?> <small class="text-muted">érték</small>
                            <?php if ($star->n_limits) { ?><small class="text-muted">+ <?= (int)$star->n_limits ?> határ</small><?php } ?>
                            <small class="d-block text-muted"><?= (int)$star->n_nights ?> éjszaka · <?= (int)$star->n_uploads ?> feltöltés</small>
                        </span>
                        <span class="vs-item__period text-md-right text-nowrap">
                            <?php if ($star->period) {
                                // "0,1234567 nap (2,96 óra)": the hours or minutes on the second line
                                $period = explode(' (', LightCurve::formatPeriod($star->period), 2); ?>
                                <?= Html::encode($period[0]) ?>
                                <?php if (isset($period[1])) { ?><small class="d-block text-muted"><?= Html::encode(rtrim($period[1], ')')) ?></small><?php } ?>
                            <?php } else { ?>
                                <span class="text-muted">–</span>
                            <?php } ?>
                        </span>
                        <span class="vs-item__range text-md-right text-nowrap">
                            <?php if ($star->measured_min !== null) { ?>
                                <?= $f->asDecimal($star->measured_min, 2) ?><?php if ($star->measured_max - $star->measured_min >= 0.005) { ?> – <?= $f->asDecimal($star->measured_max, 2) ?><?php } ?>
                                <small class="d-block text-muted">
                                    <?php if ($star->measured_max - $star->measured_min >= 0.005) { ?>Δ <?= $f->asDecimal($star->measured_max - $star->measured_min, 2) ?> · <?php } ?><?= Html::encode($star->bands) ?>
                                </small>
                            <?php } else { ?>
                                <span class="text-muted">–</span>
                            <?php } ?>
                        </span>
                    </summary>
                    <div class="vs-item__panel">
                        <div class="vs-item__loading text-muted small"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Betöltés…</div>
                    </div>
                </details>
            <?php } ?>
        </div>
        <?= LinkPager::widget(['pagination' => $pagination]) ?>
    <?php } ?>
</div>
