<?php

use app\components\discoveries\variable\VariableStars;
use app\components\science\FitsStorage;
use app\models\science\FitsUpload;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $upload FitsUpload */

$topic = new VariableStars();
$this->title = 'FITS feltöltése – ' . $topic->getTitle();
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = ['label' => $topic->getTitle(), 'url' => ['index']];
$this->params['breadcrumbs'][] = 'Feltöltés';
$this->registerJsFile('@web/js/fits-upload.js', ['depends' => [\yii\web\JqueryAsset::class]]);
$extensions = implode(' ', array_map(function ($e) { return ".$e"; }, FitsStorage::EXTENSIONS));
?>
<div class="container discoveries pt-2 pb-5">
    <h1>FITS feltöltése</h1>

    <form id="fits-upload" class="fits-upload" novalidate
          data-create-url="<?= Url::to(['create']) ?>"
          data-chunk-url="<?= Url::to(['chunk', 'id' => 900000001, 'offset' => 900000002]) ?>"
          data-max-bytes="<?= FitsStorage::MAX_TOTAL_BYTES ?>"
          data-max-files="<?= FitsStorage::MAX_FILES ?>"
          data-extensions="<?= Html::encode(implode(',', FitsStorage::EXTENSIONS)) ?>">

        <label class="fits-drop" for="fits-files">
            <input type="file" id="fits-files" multiple accept="<?= Html::encode(str_replace(' ', ',', $extensions)) ?>">
            <span class="fits-drop__title">Húzd ide a FITS fájlokat</span>
            <span class="fits-drop__or">vagy <span class="btn btn-outline-primary btn-sm">Fájlok kiválasztása</span></span>
            <span class="fits-drop__hint">
                <?= Html::encode($extensions) ?> · egy stack vagy egy éjszaka nyers képei ·
                legfeljebb <?= FitsStorage::MAX_TOTAL_BYTES / 1024 / 1024 ?> MB összesen
            </span>
        </label>

        <div id="fits-summary" class="fits-summary" hidden></div>
        <ul id="fits-list" class="fits-list list-unstyled"></ul>
        <p id="fits-privacy" class="small text-muted" hidden>
            <i class="fa fa-lock" aria-hidden="true"></i>
            A fejlécből csak a mérésekhez szükséges adatokat tároljuk: a helyszín koordinátáit, az észlelő nevét és a
            sorozatszámokat nem. A FITS fájlokat a feldolgozás után töröljük.
        </p>

        <div class="form-group">
            <label for="fits-target">Melyik csillagot mérted? <span class="text-muted">(nem kötelező)</span></label>
            <input type="text" class="form-control" id="fits-target" name="target" maxlength="64"
                   placeholder="pl. AS Cyg, R Leo vagy M 42" style="max-width: 24rem">
            <small class="form-text text-muted">
                Segít a plate solvingnak. A látómező összes ismert változócsillagát enélkül is megmérjük.
            </small>
        </div>

        <div class="form-group">
            <label for="fits-note">Megjegyzés <span class="text-muted">(nem kötelező)</span></label>
            <textarea class="form-control" id="fits-note" name="note" rows="2" maxlength="2000" style="max-width: 40rem"></textarea>
        </div>

        <div id="fits-error" class="alert alert-danger" hidden></div>

        <div id="fits-progress" class="fits-progress" hidden>
            <div class="progress"><div class="progress-bar" role="progressbar" style="width: 0%"></div></div>
            <div class="small text-muted mt-1" id="fits-progress-text"></div>
        </div>

        <button type="submit" class="btn btn-primary" id="fits-submit" disabled>
            <i class="fa fa-upload" aria-hidden="true"></i> Feltöltés és mérés
        </button>
    </form>
</div>
