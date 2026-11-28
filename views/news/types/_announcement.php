<?php

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem its subject is the Post, see Announcement */

echo $this->render('//news/_post', [
    'item' => $item,
    'action' => $item->subject->is_public ? 'közleményt tett közzé' : 'belső közleményt tett közzé',
    'modifier' => 'news-item--announcement',
]);
