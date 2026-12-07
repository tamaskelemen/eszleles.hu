<?php

use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/* @var $this yii\web\View */
/* @var $specVersion int the time of the description, so a new one is not cached */

$this->title = 'API dokumentáció';
$this->params['breadcrumbs'][] = $this->title;

$this->registerCssFile('/swagger-ui/swagger-ui.css?v=5.36.0');
// the dark theme of Swagger UI, like the site's (the colours are evened out in site.css, .api-docs)
$this->registerJs("document.documentElement.classList.add('dark-mode');", \yii\web\View::POS_HEAD);
$this->registerJsFile('/swagger-ui/swagger-ui-bundle.js?v=5.36.0', ['position' => \yii\web\View::POS_END]);
$this->registerJs('SwaggerUIBundle(' . Json::encode([
    'url' => Url::to(['/api/docs/spec', 'v' => $specVersion]),
    'dom_id' => '#swagger-ui',
    'deepLinking' => true,
    'persistAuthorization' => false,
    'tryItOutEnabled' => false,
]) . ');', \yii\web\View::POS_END);
?>
<div class="container api-docs pt-2 pb-5">
    <h1><?= Html::encode($this->title) ?></h1>
    <p>
        A rádiós meteorállomások ezen az API-n küldik az adataikat. A kipróbáláshoz az állomás API tokenje kell
        (az <strong>Authorize</strong> gombbal adhatod meg), az admin készíti az állomás oldalán.
        A kipróbált küldés valódi: az állomás adatai közé kerül.
    </p>
    <div id="swagger-ui"></div>
</div>
