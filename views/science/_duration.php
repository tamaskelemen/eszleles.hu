<?php
/* @var $ms int|float|null */
if ($ms === null) {
    echo '<span class="text-muted">–</span>';
} elseif ($ms < 60000) {
    echo number_format($ms / 1000, 1, ',', ' ') . ' mp';
} else {
    echo floor($ms / 60000) . ' p ' . round(fmod($ms, 60000) / 1000) . ' mp';
}
