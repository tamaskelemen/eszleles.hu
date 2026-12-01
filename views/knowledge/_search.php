<?php

use yii\helpers\Html;

/**
 * The search box of the knowledge base.
 */

/* @var $this yii\web\View */
/* @var $q string|null */
?>
<form class="knowledge-search" action="<?= Html::encode(\yii\helpers\Url::to(['/knowledge/index'])) ?>" method="get" role="search">
    <label class="sr-only" for="knowledge-q">Keresés a Tudástárban</label>
    <input class="form-control" type="search" id="knowledge-q" name="q" value="<?= Html::encode($q ?? '') ?>"
           placeholder="Keresés a Tudástárban, pl. kollimáció" maxlength="100">
    <button class="btn btn-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i> Keresés</button>
</form>
