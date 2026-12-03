<?php

use app\components\discoveries\variable\VariableStars;
use app\components\discoveries\variable\VariableTypes;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $present string[] the categories of the stars measured */

$topic = new VariableStars();
$this->title = 'Változócsillag-típusok – ' . $topic->getTitle();
$this->params['breadcrumbs'][] = ['label' => 'Műhely', 'url' => ['/discovery/index']];
$this->params['breadcrumbs'][] = ['label' => $topic->getTitle(), 'url' => ['index']];
$this->params['breadcrumbs'][] = 'Típusok';
?>
<div class="container discoveries pt-2 pb-5 var-types">
    <h1>Változócsillag-típusok</h1>
    <p>
        Változócsillagnak azokat a csillagokat hívjuk, amelyeknek valamelyik jellemzője – többnyire a fényessége –
        napok, évek alatt mérhetően változik. A változás oka kétféle lehet. <strong>Külső (geometriai)</strong> okból
        változik, ha a csillag fénykibocsátása állandó, csak a hozzánk jutó fény változik: ilyenek a fedési kettősök és a
        forgási változók. <strong>Belső (fizikai)</strong> okból változik, ha maga a kisugárzott fény változik: ilyenek a
        pulzáló, az eruptív és a kataklizmikus változók. Egy csillag egyszerre több csoportba is tartozhat: a Nap például
        nemradiálisan pulzál, foltos, és flerek is vannak rajta.
    </p>
    <p class="text-muted small">
        A típuskódok a VSX (AAVSO) jelölései. Összetett típusoknál a <code>|</code> jelentése „vagy” (a besorolás
        bizonytalan a felsoroltak között), a <code>+</code> jelentése „és” (mindkettő előfordul a rendszerben), a
        <code>/</code> után altípus áll (pl. <code>EA/RS</code>: aktív komponensű Algol-típusú kettős), a <code>:</code>
        bizonytalan besorolást jelöl. A csillagot az első ismert típusa szerint soroljuk kategóriába.
        Források: Szatmáry K., Vinkó J. és mtsai: <?= Html::a('Asztrofizika, 3. fejezet: Változócsillagok', VariableTypes::SOURCE_URL . 'node61.html',
            ['target' => '_blank', 'rel' => 'noopener']) ?> (SZTE) és a <?= Html::a('VSX típuslistája', 'https://vsx.aavso.org/index.php?view=about.vartypes',
            ['target' => '_blank', 'rel' => 'noopener']) ?>.
    </p>

    <nav class="var-types__nav mb-4">
        <?php foreach (VariableTypes::CATEGORIES as $key => $category) { ?>
            <a href="#<?= $key ?>" class="btn btn-sm btn-outline-secondary"><?= Html::encode($category[0]) ?></a>
        <?php } ?>
    </nav>

    <?php foreach (VariableTypes::CATEGORIES as $key => $category) {
        $source = VariableTypes::getSourceUrl($key); ?>
        <section id="<?= $key ?>" class="var-types__category">
            <h2 class="h4"><?= Html::encode($category[0]) ?></h2>
            <p><?= Html::encode($category[2]) ?></p>
            <p class="small">
                <?php if (in_array($key, $present, true)) { ?>
                    <?= Html::a('A mért csillagok ebben a kategóriában', ['index', 'kategoria' => $key, 'allapot' => 'mind']) ?>
                <?php } else { ?>
                    <span class="text-muted">Még nincs ilyen mért csillagunk.</span>
                <?php } ?>
                <?php if ($source) { ?>
                    · <?= Html::a('Bővebben, ábrákkal (SZTE jegyzet) <i class="fa fa-external-link" aria-hidden="true"></i>', $source,
                        ['target' => '_blank', 'rel' => 'noopener']) ?>
                <?php } ?>
            </p>
            <dl class="var-types__list">
                <?php foreach (VariableTypes::ofCategory($key) as $code => [, $name, $text]) { ?>
                    <dt><code><?= Html::encode($code) ?></code> <?= Html::encode($name) ?></dt>
                    <dd><?= Html::encode($text) ?></dd>
                <?php } ?>
            </dl>
        </section>
    <?php } ?>
</div>
