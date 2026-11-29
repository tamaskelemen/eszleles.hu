<?php

use app\components\news\NewsTypes;
use yii\helpers\Html;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $filters string[] the slugs that are on */
/* @var $disabled bool guests see the filters but can not use them */

/**
 * @param string[] $slugs
 * @return string
 */
$url = function (array $slugs) {
    return Url::to($slugs ? ['/news/index', 'szuro' => implode(',', $slugs)] : ['/news/index']);
};

$entry = function ($label, $icon, $active, $href, $toggle) use ($disabled) {
    $content = Html::tag('span', '<i class="fa fa-' . $icon . '"></i>', ['class' => 'news-filters__icon', 'aria-hidden' => 'true'])
        . Html::tag('span', Html::encode($label), ['class' => 'news-filters__label'])
        . ($toggle ? Html::tag('span', '<i class="fa fa-check"></i>', ['class' => 'news-filters__check', 'aria-hidden' => 'true']) : '');
    $class = 'news-filters__link' . ($active ? ' is-active' : '');

    if ($disabled) {
        return Html::tag('span', $content, ['class' => $class, 'aria-disabled' => 'true']);
    }

    return Html::a($content, $href, [
        'class' => $class,
        'aria-current' => $active && !$toggle ? 'page' : null,
        'aria-pressed' => $toggle ? ($active ? 'true' : 'false') : null,
        'role' => $toggle ? 'button' : null,
    ]);
};
?>
<nav class="news-filters <?= $disabled ? 'news-filters--disabled' : '' ?>" aria-label="Hírek szűrése">
    <h2 class="news-filters__title">Szűrés</h2>
    <ul class="news-filters__list">
        <li><?= $entry('Minden hír', 'th-list', !$filters, $url([]), false) ?></li>
        <?php foreach (NewsTypes::getFilters() as $slug => $filter) {
            $on = in_array($slug, $filters, true);
            // a click turns this one on or off, the others stay as they are
            $next = $on ? array_values(array_diff($filters, [$slug])) : NewsTypes::parseFilters(array_merge($filters, [$slug]));
            ?>
            <li><?= $entry($filter['label'], $filter['icon'], $on, $url($next), true) ?></li>
        <?php } ?>
    </ul>
    <?php if ($disabled) { ?>
        <p class="news-filters__hint">
            <?= Html::a('Lépj be', ['/site/login']) ?>, hogy szűrhesd a híreket.
        </p>
    <?php } ?>
</nav>
