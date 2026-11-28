<?php

use app\components\news\SkyEventNews;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider of SkyEvent */

$this->title = 'Égi események';
$formatter = Yii::$app->formatter;
?>
<div class="admin-sky-events container pt-4">
    <h1><?= Html::encode($this->title) ?></h1>

    <p class="text-muted">
        Az itt felvett események kétszer jelennek meg a Hírekben: az esemény napján reggel
        <?= SkyEventNews::WARNING_HOUR ?> órakor egy előzetes (ha az esemény ennél korábban van, előző nap), majd az
        esemény időpontjában maga az esemény. A holdfázisokat nem kell felvenni, azok maguktól jönnek.
    </p>

    <p><?= Html::a('Új égi esemény', ['/admin/sky-event-create'], ['class' => 'btn btn-primary']) ?></p>

    <div class="table-responsive">
        <table class="table table-sm table-striped">
            <thead>
            <tr>
                <th>Időpont</th>
                <th>Cím</th>
                <th>Előzetes</th>
                <th>Kép</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($dataProvider->getModels() as $event) {
                /** @var app\models\SkyEvent $event */
                $eventTime = strtotime($event->event_at);
                ?>
                <tr class="<?= $eventTime < time() ? 'text-muted' : '' ?>">
                    <td><?= Html::encode($formatter->asDatetime($eventTime, 'yyyy. MMMM d., HH:mm')) ?></td>
                    <td><?= Html::a(Html::encode($event->title), ['/admin/sky-event-update', 'id' => $event->id]) ?></td>
                    <td><?= Html::encode($formatter->asDatetime(SkyEventNews::getWarningTime($eventTime), 'MMMM d., HH:mm')) ?></td>
                    <td><?= $event->image_path ? 'van' : '' ?></td>
                    <td class="text-right">
                        <?= Html::a('Törlés', ['/admin/sky-event-delete', 'id' => $event->id], [
                            'class' => 'btn btn-sm btn-outline-danger',
                            'data' => ['method' => 'post', 'confirm' => 'Biztosan törlöd? A Hírekből is eltűnik.'],
                        ]) ?>
                    </td>
                </tr>
            <?php } ?>
            <?php if (!$dataProvider->getCount()) { ?>
                <tr><td colspan="5" class="text-muted">Még nincs égi esemény.</td></tr>
            <?php } ?>
            </tbody>
        </table>
    </div>

    <?= \yii\widgets\LinkPager::widget(['pagination' => $dataProvider->getPagination()]) ?>
</div>
