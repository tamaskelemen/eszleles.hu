<?php
use yii\helpers\Html;

/* @var $label string */
/* @var $url string */
?>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0;">
    <tr>
        <td style="background:#ff6a4d; border-radius:6px;">
            <a href="<?= Html::encode($url) ?>"
               style="display:inline-block; padding:13px 26px; font-family:'Barlow', 'Segoe UI', Helvetica, Arial, sans-serif; font-size:16px; font-weight:600; color:#220a04; text-decoration:none; border-radius:6px;"><?= Html::encode($label) ?></a>
        </td>
    </tr>
</table>
<p style="margin:0 0 18px; font-size:13px; color:#6b7a7d;">
    Ha a gomb nem működik, másold be ezt a címet a böngésződbe:<br>
    <a href="<?= Html::encode($url) ?>" style="color:#c2391d; word-break:break-all;"><?= Html::encode($url) ?></a>
</p>
