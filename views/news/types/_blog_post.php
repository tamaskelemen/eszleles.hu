<?php

/* @var $this yii\web\View */
/* @var $item app\models\NewsItem its subject is the Post, see BlogPost */

echo $this->render('//news/_post', [
    'item' => $item,
    'action' => 'blogot írt',
    'modifier' => 'news-item--blog',
]);
