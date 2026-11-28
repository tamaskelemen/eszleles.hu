<?php

use app\models\Observe;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem its subject is the list of observations, latest first, see ObservationUpload */

// thumbnails shown of a group, the rest is a "+n"
$thumbnailCount = 6;

/** @var Observe[] $observations */
$observations = $item->subject;
$user = $item->user;
$userLink = Html::a(Html::encode($user->name), ['/user/profile', 'id' => $user->id], ['class' => 'news-item__author']);

if (count($observations) === 1) {
    $observation = $observations[0];
    $typeName = Observe::getTypeName($observation->type);

    echo $this->render('//news/_compact', [
        'item' => $item,
        'picture' => $observation->thumbnail !== null
            ? Html::img($observation->getThumbnailPath(), ['alt' => '', 'loading' => 'lazy'])
            : $this->render('//_common-items/_typeIcon', ['type' => $observation->type]),
        'url' => $observation->getViewUrl(),
        'text' => $userLink . ' feltöltött egy észlelést: '
            . Html::a(Html::encode($observation->object_name), $observation->getViewUrl())
            . ' <span class="news-item__type">' . $this->render('//_common-items/_typeIcon', ['type' => $observation->type])
            . Html::encode($typeName) . '</span>',
    ]);

    return;
}

$thumbnails = '';
foreach (array_slice($observations, 0, $thumbnailCount) as $observation) {
    $thumbnails .= Html::a(
        Html::img($observation->getThumbnailPath(), ['alt' => $observation->object_name, 'loading' => 'lazy']),
        $observation->getViewUrl(),
        ['class' => 'news-item__thumb', 'title' => $observation->object_name]
    );
}
$rest = count($observations) - $thumbnailCount;
if ($rest > 0) {
    $thumbnails .= Html::a('+' . $rest, ['/user/profile', 'id' => $user->id, '#' => 'eszlelesek'], [
        'class' => 'news-item__thumb news-item__thumb--more',
        'title' => 'A többi észlelés a profilján',
    ]);
}

echo $this->render('//news/_compact', [
    'item' => $item,
    'picture' => Html::img($user->getAvatarUrl(), ['class' => 'avatar', 'alt' => '']),
    'url' => ['/user/profile', 'id' => $user->id],
    'text' => $userLink . ' ' . count($observations) . ' észlelést töltött fel',
    'extra' => Html::tag('div', $thumbnails, ['class' => 'news-item__thumbs']),
]);
