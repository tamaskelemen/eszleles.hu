<?php

use app\components\discoveries\variable\VariableTypes;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $type string|null the VSX type string */

// every part of a compound type ("DSCT|GDOR|SXPHE", "EA/RS", "E:") with its own info tip
$parts = VariableTypes::parse($type);
$category = VariableTypes::categoryOf($type);
?>
<?php if (!$parts) { ?>
    –
<?php } else { ?>
    <span class="var-type">
        <?php foreach ($parts as $part) { ?>
            <?php if ($part['joiner']) { ?><span class="text-muted"><?= $part['joiner'] ?></span><?php } ?>
            <span class="var-type__part">
                <code><?= Html::encode($part['code']) ?></code>
                <?php if ($part['type']) { ?><?= Html::encode($part['type'][1]) ?><?php } ?><?=
                $this->render('//_common-items/_infoTip', ['label' => 'Mit jelent: ' . $part['code'] . '?',
                    'text' => VariableTypes::describe($part)]) ?>
            </span>
        <?php } ?>
    </span>
<?php } ?>
<small class="d-block text-muted">
    <?= Html::encode(VariableTypes::getLabel($category)) ?><?=
    $this->render('//_common-items/_infoTip', ['label' => 'Mit jelent: ' . VariableTypes::getLabel($category) . '?',
        'text' => VariableTypes::getText($category)]) ?>
</small>
