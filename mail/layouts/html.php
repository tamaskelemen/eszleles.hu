<?php
use yii\helpers\Html;

/* @var $this \yii\web\View view component instance */
/* @var $message \yii\mail\MessageInterface the message being composed */
/* @var $content string main view render result */

// email clients understand tables and inline styles only, so the colors of web/css/site.css are repeated here
$home = Yii::$app->params['homeUrl'];
$preheader = $this->params['preheader'] ?? '';
$font = "'Barlow', 'Segoe UI', Helvetica, Arial, sans-serif";
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="hu" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=<?= Yii::$app->charset ?>" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="color-scheme" content="light" />
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>
</head>
<body style="margin:0; padding:0; background:#eef1f1;">
<?php $this->beginBody() ?>
<?php if ($preheader !== '') { ?>
    <div style="display:none; max-height:0; overflow:hidden; mso-hide:all;"><?= Html::encode($preheader) ?></div>
<?php } ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef1f1;">
    <tr>
        <td align="center" style="padding:32px 12px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">
                <tr>
                    <td style="background:#0f1517; border-radius:10px 10px 0 0; padding:18px 28px; border-bottom:3px solid #ff6a4d;">
                        <a href="<?= Html::encode($home) ?>" style="text-decoration:none; color:#ffffff;">
                            <img src="<?= Html::encode($home) ?>/brand-logo.png" width="46" height="44" alt="VCSE"
                                 style="display:inline-block; vertical-align:middle; border:0; width:46px; height:44px;">
                            <span style="display:inline-block; vertical-align:middle; margin-left:10px; font-family:<?= $font ?>; font-size:22px; font-weight:600; color:#ffffff;">Észlelés.hu</span>
                        </a>
                    </td>
                </tr>
                <tr>
                    <td style="background:#ffffff; padding:32px 28px; font-family:<?= $font ?>; font-size:16px; line-height:1.55; color:#1d2629;">
                        <?= $content ?>
                    </td>
                </tr>
                <tr>
                    <td style="background:#ffffff; border-radius:0 0 10px 10px; border-top:1px solid #e1e6e7; padding:18px 28px; font-family:<?= $font ?>; font-size:13px; line-height:1.5; color:#6b7a7d;">
                        Tiszta eget!<br>
                        Az Észlelés.hu csapata
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:18px 12px; font-family:<?= $font ?>; font-size:12px; line-height:1.5; color:#8a9799;">
                        <a href="<?= Html::encode($home) ?>" style="color:#8a9799;">eszleles.hu</a>
                        &nbsp;·&nbsp; a Vega Csillagászati Egyesület észlelésmegosztó oldala
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
