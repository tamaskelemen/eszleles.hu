<?php

use app\models\Activity;
use app\widgets\GridView;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $searchModel app\models\ActivitySearch */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $showUser bool */
?>
<?= GridView::widget([
    'dataProvider' => $dataProvider,
    'filterModel' => $searchModel,
    'options' => ['class' => 'grid-view table-responsive'],
    'emptyText' => 'Nincs megjeleníthető tevékenység.',
    'columns' => [
        [
            'attribute' => 'created_at',
            'mobile' => GridView::MOBILE_META,
        ],
        [
            'attribute' => 'userName',
            'label' => $searchModel->getAttributeLabel('userName'),
            'format' => 'raw',
            'visible' => $showUser,
            'value' => function (Activity $model) {
                return $this->render('_activityUser', ['user' => $model->user]);
            },
        ],
        [
            'attribute' => 'type',
            'filter' => Activity::getAllTypes(),
            'mobile' => GridView::MOBILE_TITLE,
            'value' => 'typeName',
            'contentOptions' => function (Activity $model) {
                return $model->type === Activity::TYPE_LOGIN_FAILED ? ['class' => 'text-danger'] : [];
            },
        ],
        [
            'attribute' => 'observationName',
            'label' => $searchModel->getAttributeLabel('observationName'),
            'format' => 'raw',
            'value' => function (Activity $model) {
                return $this->render('_activitySubject', ['model' => $model]);
            },
        ],
        [
            'attribute' => 'ip',
            'mobile' => GridView::MOBILE_META,
        ],
        [
            'attribute' => 'user_agent',
            'contentOptions' => ['style' => 'overflow-wrap: anywhere'],
        ],
    ],
]) ?>
