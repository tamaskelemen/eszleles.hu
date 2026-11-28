<?php

use app\components\MoonPhases;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem see MoonPhase */

$phase = $item->getPayloadValue('phase');
$name = MoonPhases::getNames()[$phase];
// to the nearest minute, like the tables of the phases
$time = (int)round($item->getPayloadValue('time') / 60) * 60;

// the lit part as seen from the northern hemisphere
$shapes = [
    MoonPhases::NEW_MOON => '',
    MoonPhases::FIRST_QUARTER => '<path class="moon-icon__lit" d="M12 2a10 10 0 0 1 0 20z"/>',
    MoonPhases::FULL_MOON => '<circle class="moon-icon__lit" cx="12" cy="12" r="10"/>',
    MoonPhases::LAST_QUARTER => '<path class="moon-icon__lit" d="M12 2a10 10 0 0 0 0 20z"/>',
];

$hints = [
    MoonPhases::NEW_MOON => 'Sötét égbolt: a következő éjszakák a legjobbak a mélyég-észleléshez.',
    MoonPhases::FIRST_QUARTER => 'Esténként fent van, a terminátor mentén látványosak a kráterek.',
    MoonPhases::FULL_MOON => 'Egész éjjel fent van, a halvány objektumoknak nem kedvez.',
    MoonPhases::LAST_QUARTER => 'Éjfél körül kel, az esti órák sötétek.',
];

$icon = '<svg class="moon-icon" viewBox="0 0 24 24" width="40" height="40" aria-hidden="true">'
    . '<circle class="moon-icon__dark" cx="12" cy="12" r="10"/>' . $shapes[$phase] . '</svg>';

echo $this->render('//news/_compact', [
    'item' => $item,
    'picture' => $icon,
    'text' => '<b>' . Html::encode($name) . '</b> – '
        . Yii::$app->formatter->asDatetime($time, 'MMMM d., HH:mm') . ' (budapesti idő)',
    'extra' => Html::tag('p', Html::encode($hints[$phase]), ['class' => 'news-item__hint']),
    'modifier' => 'news-item--sky',
]);
