<?php
// SPDX-License-Identifier: MIT
// Both the chart and its rows belong to the same already-authorized figure.
$numbers=array_flip(array_column($wheelPositions,'body'));
$wheelText=static fn(string $id): string=>cms_h(cms_t('visualizer_wheel_'.$id));
?>
<?php if($wheelPairs): ?>
<div class="astro-wheel-picker" data-wheel-picker>
<label hidden data-wheel-control><?=$wheelText('select')?>
<select data-wheel-select><option value=""><?=$wheelText('all')?></option></select></label>
<output data-wheel-reading aria-live="polite"></output>
<div data-wheel-orb-guide hidden>
<p><?=$wheelText('arc_legend')?></p>
<label><?=$wheelText('orb_scale')?> <meter data-wheel-meter min="0"></meter> <span data-wheel-limit></span></label>
</div>
<details <?=!empty($wheelHasSeparateTable)?'hidden':''?>>
<summary><?=$wheelText('aspects')?></summary>
<table><thead><tr><th scope="col"><?=$wheelText('pair')?></th><th scope="col"><?=$wheelText('angle')?></th>
<th scope="col"><?=$wheelText('distance')?></th><th scope="col"><?=$wheelText('orb')?></th></tr></thead>
<tbody><?php foreach($wheelPairs as $i=>$pair):
    $a=$pair['a'];$b=$pair['b'];
    if(!isset($numbers[$a],$numbers[$b])) continue;
    $preferred=$wheelRulers!==null&&in_array($a,$wheelRulers,true)&&in_array($b,$wheelRulers,true);
?>
<tr data-wheel-key="aspect-<?=(int)$i?>" data-first="<?=$numbers[$a]+1?>" data-second="<?=$numbers[$b]+1?>"
    data-orb="<?=cms_h($pair['orb'])?>" data-limit="<?=cms_h($pair['limit'])?>" <?=$preferred?'data-preferred':''?>>
<th scope="row"><?=$wheelBody($a)?> · <?=$wheelBody($b)?></th>
<td><?=cms_h($pair['aspect'])?>°</td><td><?=cms_h($pair['separation'])?>°</td><td><?=cms_h($pair['orb'])?>°</td></tr>
<?php endforeach; ?></tbody></table></details></div>
<link rel="stylesheet" href="/templates/admin/assets/astrology/wheel-selection.css?v=3">
<script type="module" src="/templates/admin/assets/astrology/wheel-selection.js?v=3"></script>
<?php endif; ?>
