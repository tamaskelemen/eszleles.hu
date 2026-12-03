<?php

use app\components\discoveries\variable\Aavso;
use app\components\discoveries\variable\LightCurve;
use app\models\science\VariableMeasurement;
use app\models\science\VariableStar;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $star VariableStar */
/* @var $measurements VariableMeasurement[] by time */

// the zoomable chart of our measurements on the AAVSO light curve (web/js/light-curve-compare.js, uPlot), made on
// demand: AAVSO is asked only when the button is clicked; members only (star-aavso refuses guests too)
if (Yii::$app->user->isGuest) {
    return;
}
$this->registerCssFile('@web/uplot/uPlot.min.css');
$this->registerJsFile('@web/uplot/uPlot.iife.min.js');
$this->registerJsFile('@web/js/light-curve-compare.js');

$userId = Yii::$app->user->id;
$flagLabels = VariableMeasurement::getFlagLabels();
$ours = [];
foreach ($measurements as $m) {
    if ($m->jd === null || $m->magnitude === null) {
        continue;
    }
    $upload = $m->file->upload;
    $ours[] = [
        'jd' => (float)$m->jd,
        'mag' => (float)$m->magnitude,
        'err' => $m->upper_limit || $m->error === null ? null : (float)$m->error,
        'band' => $m->band,
        'limit' => (bool)$m->upper_limit,
        'doubtful' => $m->isDoubtful(),
        'estimated' => $m->method === VariableMeasurement::METHOD_ESTIMATED,
        'mine' => $userId !== null && (int)$upload->user_id === (int)$userId,
        'observer' => $upload->user ? $upload->user->name : null,
        'flags' => array_map(function ($flag) use ($flagLabels) { return $flagLabels[$flag] ?? $flag; }, $m->flags ?: []),
        'url' => Url::to(['view', 'id' => $upload->id]),
    ];
}
if (!$ours) {
    return;
}

$config = [
    'ours' => $ours,
    'aavsoUrl' => Url::to(['star-aavso', 'id' => $star->id]),
    'colors' => LightCurve::BAND_COLORS + ['Vis.' => '#d9b98c'],
    'defaultColor' => LightCurve::BAND_DEFAULT,
    // the ZTF g light curve is one color, whatever the bands of the others are
    'ztfColor' => '#4c8dff',
    'range' => $star->max_mag !== null && $star->min_mag !== null ? [
        (float)$star->max_mag,
        $star->min_is_amplitude ? (float)$star->max_mag + (float)$star->min_mag : (float)$star->min_mag,
    ] : null,
];
?>
<section class="lc-compare mt-4" data-config="<?= Html::encode(Json::encode($config)) ?>">
    <h2 class="h4 mb-2">Összevetés az AAVSO és a ZTF fénygörbéjével</h2>

    <button type="button" class="btn btn-primary lc-compare__start">
        <i class="fa fa-line-chart" aria-hidden="true"></i>
        Adatok összehasonlítása a hivatalos AAVSO fénygörbékkel
    </button>

    <div class="lc-compare__body" hidden>
        <div class="lc-compare__controls small">
            <span class="lc-compare__layers"></span>
            <span class="lc-compare__bands"></span>
            <span class="lc-compare__zoom btn-group btn-group-sm" role="group" aria-label="Nagyítás">
                <button type="button" class="btn btn-outline-secondary" data-zoom="back" disabled>Vissza</button>
                <button type="button" class="btn btn-outline-secondary" data-zoom="ours">Saját időszak</button>
                <button type="button" class="btn btn-outline-secondary" data-zoom="all">Teljes</button>
            </span>
        </div>

        <div class="lc-compare__status small text-muted mb-2" aria-live="polite"></div>

        <div class="lc-compare__chart">
            <div class="lc-compare__loading" hidden>
                <span class="spinner-border text-light" role="status" aria-hidden="true"></span>
                <span>Várjuk az AAVSO válaszát…</span>
            </div>
        </div>

        <p class="small text-muted mt-2 mb-0">
            <span class="lc-compare__key lc-compare__key--mine"></span> saját mérésem ·
            <span class="lc-compare__key lc-compare__key--site"></span> eszleles.hu ·
            <span class="lc-compare__key lc-compare__key--aavso"></span> AAVSO ·
            <span class="lc-compare__key lc-compare__key--ztf"></span> ZTF g ·
            ▽ felső határ · halvány = kétes, üres = becsült · a szín a sáv (a ZTF g mindig kék).
            <br>
            Egy szakasz kijelölésével nagyít, dupla kattintásra vagy a „Teljes” gombra kattintva visszaáll. Egy pontra
            mutatva látszanak a részletei, a mi pontjainkra kattintva megnyílik a feltöltésük. A fényesebb van fent, az
            idő UT.
            <br>
            A ZTF g sáv nem a V: ugyanaz a csillag benne a színétől függően néhány tizeddel eltérhet. A ZTF 2018 óta
            méri az eget −31° deklinációtól északra, a kb. 12,5 magnál fényesebbeken telítődik. Egy csillag ZTF-görbéjét
            az első mérése után a háttérben kérjük le (havonta legfeljebb egyszer frissül, ha új mérés jön).
            <?php if (!Aavso::isConfigured()) { ?>
                <br><strong>Az AAVSO adataihoz egy AAVSO-fiók API tokenje kell</strong> (<code>aavsoToken</code> a
                <code>config/params_local.php</code>-ban), addig csak a mi méréseink látszanak.
            <?php } ?>
        </p>
    </div>
</section>
