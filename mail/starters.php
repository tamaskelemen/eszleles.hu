<?php
use yii\helpers\Html;

/* @var $this \yii\web\View */
/** @var $params array */

$home = Yii::$app->params['homeUrl'];
$this->title = 'Elindult az eszleles.hu!';
$this->params['preheader'] = 'A régi észleléseid is fent vannak, és már be is léphetsz.';
?>
<h1 style="margin:0 0 18px; font-size:22px; line-height:1.3; color:#0f1517;">Kedves Észlelő!</h1>

<p style="margin:0 0 14px;">
    Elindult a Vega Csillagászati Egyesület új észlelésfeltöltője, az
    <a href="<?= Html::encode($home) ?>" style="color:#c2391d;">eszleles.hu</a>.
</p>
<p style="margin:0 0 14px;">
    Ezt a levelet azért kapod, mert a Te valamelyik észlelésed is fent van. Az elmúlt 30 évben a táborokban készült,
    vagy az egyesület honlapjára beküldött képek, észlelések folyamatosan gyűjtve voltak, melyek azután a VEGA-ban
    vagy a honlapon jelentek meg. Innen szedtük ezeket össze, hogy könnyebben kereshető formában lehessen tárolni,
    megosztani őket.
</p>
<p style="margin:0;">
    Az észlelésed feltöltésével automatikusan létrejött egy hozzád tartozó felhasználói fiók. A fiókodba ezzel az
    email címeddel tudsz belépni, jelszót pedig az „Elfelejtett jelszó” funkcióval tudsz hozzá megadni:
</p>

<?= $this->render('_button', ['label' => 'Jelszó beállítása', 'url' => $home . '/elfelejtett-jelszo']) ?>
