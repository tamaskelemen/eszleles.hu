<?php

use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem its subject is the SkyEvent, see SkyEventNow */

/** @var app\models\SkyEvent $event */
$event = $item->subject;

$text = '<p><span class="news-item__type"><i class="fa fa-star" aria-hidden="true"></i> Égi esemény · '
    . Html::encode(Yii::$app->formatter->asDatetime(strtotime($event->event_at), 'MMMM d., HH:mm')) . '</span></p>';
$description = trim((string)$event->description);
if ($description !== '') {
    $text .= '<p class="news-item__description">' . nl2br(Html::encode($description)) . '</p>';
}

$image = null;
if ($event->image_path) {
    $image = Html::img($event->image_path, [
        'alt' => $event->title,
        'width' => $event->image_width,
        'height' => $event->image_height,
        'loading' => 'lazy',
    ]);
    if ($event->link_url) {
        $image = Html::a($image, $event->link_url, ['target' => '_blank', 'rel' => 'noopener', 'tabindex' => -1]);
    }
}

echo $this->render('//news/_card', [
    'item' => $item,
    'title' => $event->title,
    'url' => null,
    'text' => $text,
    'image' => $image,
    'footer' => $event->link_url
        ? Html::a('További részletek <i class="fa fa-external-link" aria-hidden="true"></i>', $event->link_url, ['target' => '_blank', 'rel' => 'noopener'])
        : null,
    'modifier' => 'news-item--sky',
]);
