<?php

use yii\helpers\Html;
use yii\helpers\StringHelper;

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem its subject is the SkyEvent, see SkyEventWarning */

/** @var app\models\SkyEvent $event */
$event = $item->subject;
$formatter = Yii::$app->formatter;
$eventTime = strtotime($event->event_at);

// the day as seen when the warning comes out
$days = (int)round((strtotime(date('Y-m-d', $eventTime)) - strtotime(date('Y-m-d', strtotime($item->published_at)))) / 86400);
$day = [0 => 'Ma', 1 => 'Holnap'][$days] ?? $formatter->asDate($eventTime, 'MMMM d.') . ',';
$when = $day . ' ' . $formatter->asTime($eventTime, 'HH:mm') . '-kor';

$title = Html::encode($event->title);
if ($event->link_url) {
    $title = Html::a($title, $event->link_url, ['target' => '_blank', 'rel' => 'noopener']);
}

$description = trim((string)$event->description);

echo $this->render('//news/_compact', [
    'item' => $item,
    'picture' => '<i class="fa fa-bell" aria-hidden="true"></i>',
    'text' => '<b>' . Html::encode($when) . ':</b> ' . $title,
    'extra' => $description !== ''
        ? Html::tag('p', Html::encode(StringHelper::truncate($description, 160)), ['class' => 'news-item__hint'])
        : null,
    'modifier' => 'news-item--sky',
]);
