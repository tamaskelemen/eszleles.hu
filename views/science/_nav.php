<?php

use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */

$route = Yii::$app->controller->route;
$items = [
    'science/index' => 'Áttekintés',
    'science/jobs' => 'Feladatok',
    'science/results' => 'Eredmények',
    'science/log' => 'Napló',
];
?>
<ul class="nav nav-tabs mb-3 science-nav">
    <?php foreach ($items as $itemRoute => $label) { ?>
        <li class="nav-item">
            <a class="nav-link <?= $route === $itemRoute || ($itemRoute === 'science/jobs' && $route === 'science/job')
            || ($itemRoute === 'science/results' && $route === 'science/image') ? 'active' : '' ?>"
               href="<?= Url::to(['/' . $itemRoute]) ?>"><?= Html::encode($label) ?></a>
        </li>
    <?php } ?>
</ul>
