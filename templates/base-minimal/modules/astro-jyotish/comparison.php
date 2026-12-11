<?php
// SPDX-License-Identifier: MIT
if($guide['id']==='house-lord'): ?>
<p><?=$planet($facts['lagna_lord'])?> · <?=$t('house')?> <?=cms_h($facts['lagna_lord_house'])?></p>
<?php elseif($guide['id']==='birth-dasha'): ?>
<p><?=$t('nakshatra')?> <?=cms_h($facts['moon_nakshatra'])?> · <?=$planet($facts['birth_period_ruler'])?></p>
<?php elseif($guide['id']==='positional-strength'): ?>
<p><?=implode(', ',array_map($planet,$facts['sthana_leaders']))?> · <?=cms_h($facts['sthana_virupas'])?> <?=$t('virupas')?></p>
<?php elseif($guide['id']==='raw-sarva'): foreach(['highest'=>'sarva_high','lowest'=>'sarva_low'] as $bound=>$label): ?>
<p><?=$t($label)?> · <?=cms_h(implode(', ',$facts['sarva'][$bound.'_signs']))?> (<?=cms_h($facts['sarva'][$bound.'_points'])?>)</p>
<?php endforeach; endif; ?>
