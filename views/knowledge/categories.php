<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $categories app\models\KnowledgeCategory[] */
/* @var $counts int[] number of articles by category id */

$this->title = 'Tudástár kategóriák';
$this->params['breadcrumbs'][] = ['label' => 'Tudástár', 'url' => ['/knowledge/index']];
$this->params['breadcrumbs'][] = 'Kategóriák';
?>
<div class="container knowledge pt-2 pb-5">
    <h1>Kategóriák</h1>

    <p><?= Html::a('<i class="fa fa-plus" aria-hidden="true"></i> Új kategória', ['/knowledge/category-create'], ['class' => 'btn btn-outline']) ?></p>

    <?php if ($categories === []) { ?>
        <p class="text-muted">Még nincs kategória.</p>
    <?php } else { ?>
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Sorrend</th>
                    <th>Cím</th>
                    <th>Cikkek</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $category) { ?>
                    <tr>
                        <td><?= (int)$category->sort ?></td>
                        <td><?= Html::a(Html::encode($category->title), $category->getUrl()) ?></td>
                        <td><?= (int)($counts[$category->id] ?? 0) ?></td>
                        <td class="text-right">
                            <?= Html::a('Módosítás', ['/knowledge/category-update', 'id' => $category->id], ['class' => 'btn btn-sm btn-outline']) ?>
                            <?php if ($category->isEmpty()) { ?>
                                <?= Html::a('Törlés', ['/knowledge/category-delete', 'id' => $category->id], [
                                    'class' => 'btn btn-sm btn-outline-danger',
                                    'data' => ['method' => 'post', 'confirm' => 'Biztosan törlöd ezt a kategóriát?'],
                                ]) ?>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    <?php } ?>
</div>
