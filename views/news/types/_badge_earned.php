<?php

use app\components\Badges;
use app\components\news\FeedComments;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem its subject is the list of badges, latest first, see BadgeEarned */

/** @var app\models\UserBadge[] $badges */
$badges = $item->subject;
$user = $item->user;
$categories = Badges::getCategories();
$userLink = Html::a(Html::encode($user->name), ['/user/profile', 'id' => $user->id], ['class' => 'news-item__author']);

$renderMark = function ($badge) use ($categories) {
    return $this->render('//_common-items/_badge', ['category' => $categories[$badge->category], 'level' => $badge->getLevel()]);
};
$profileUrl = function ($badge) use ($categories, $user) {
    $section = $categories[$badge->category]['group'] === Badges::GROUP_PROGRAM ? 'eszleloprogramok' : 'jelvenyek';
    return ['/user/profile', 'id' => $user->id, '#' => $section];
};

$latest = $badges[0];

// members can like it and congratulate right here, see Likes and FeedComments (one like for the whole group)
$box = FeedComments::of($item);
$comments = Html::tag('div', $this->render('//_common-items/_like', ['target' => $item]), ['class' => 'news-item__actions'])
    . ($box !== null ? $this->render('//news/_comments', ['box' => $box]) : '');

if (count($badges) === 1) {
    echo $this->render('//news/_compact', [
        'item' => $item,
        'user' => $user,
        'text' => $userLink . ' új jelvényt kapott: ' . Html::a(Html::encode($latest->title), $profileUrl($latest))
            . Html::tag('span', $renderMark($latest), ['class' => 'news-item__inline-badge']),
        'footer' => $comments,
        'modifier' => 'news-item--badge',
    ]);

    return;
}

$marks = '';
foreach ($badges as $badge) {
    $marks .= $renderMark($badge);
}

echo $this->render('//news/_compact', [
    'item' => $item,
    'user' => $user,
    'text' => $userLink . ' ' . Html::a(count($badges) . ' új jelvényt', $profileUrl($latest)) . ' kapott',
    'extra' => Html::tag('div', $marks, ['class' => 'news-item__badges']),
    'footer' => $comments,
    'modifier' => 'news-item--badge',
]);
