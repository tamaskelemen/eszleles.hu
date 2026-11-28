<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider of Post */

$this->title = 'Közlemények';
$formatter = Yii::$app->formatter;
?>
<div class="admin-announcements container pt-4">
    <h1><?= Html::encode($this->title) ?></h1>

    <p class="text-muted">
        Egy új közleményről minden tag értesítést kap. A nyilvánosak a főoldalon és a
        <?= Html::a('Közlemények', ['/post/announcements']) ?> oldalon jelennek meg, a belsőket csak a bejelentkezett
        tagok látják. Mindegyik megjelenik a profilodon és a Hírekben is.
    </p>

    <p><?= Html::a('Új közlemény', ['/admin/announcement-create'], ['class' => 'btn btn-primary']) ?></p>

    <div class="table-responsive">
        <table class="table table-sm table-striped">
            <thead>
            <tr>
                <th>Létrehozva</th>
                <th>Cím</th>
                <th>Láthatóság</th>
                <th>Hozzászólás</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($dataProvider->getModels() as $post) {
                /** @var app\models\Post $post */
                ?>
                <tr>
                    <td><?= Html::encode($formatter->asDatetime($post->created_at, 'yyyy. MMMM d., HH:mm')) ?></td>
                    <td><?= Html::a(Html::encode($post->title), $post->getUrl()) ?></td>
                    <td><?= $post->is_public ? 'nyilvános' : 'belső' ?></td>
                    <td><?= $post->getCommentCount() ?></td>
                    <td class="text-right text-nowrap">
                        <?= Html::a('Módosítás', ['/admin/announcement-update', 'id' => $post->id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                        <?= Html::a('Törlés', ['/post/delete', 'id' => $post->id], [
                            'class' => 'btn btn-sm btn-outline-danger',
                            'data' => ['method' => 'post', 'confirm' => 'Biztosan törlöd? A hozzászólásai is törlődnek.'],
                        ]) ?>
                    </td>
                </tr>
            <?php } ?>
            <?php if (!$dataProvider->getCount()) { ?>
                <tr><td colspan="5" class="text-muted">Még nincs közlemény.</td></tr>
            <?php } ?>
            </tbody>
        </table>
    </div>

    <?= \yii\widgets\LinkPager::widget(['pagination' => $dataProvider->getPagination()]) ?>
</div>
