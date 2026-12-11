<?php
// SPDX-License-Identifier: MIT
// Both the chart and its rows belong to the same already-authorized figure.
$numbers=array_flip(array_column($wheelPositions,'body'));
$wheelText=static fn(string $id): string=>cms_h(cms_t('visualizer_wheel_'.$id));
?>
<details class="astro-wheel-layers" data-wheel-layers hidden>
<summary><?=cms_h(cms_t('visualizer_layers'))?></summary>
<?php foreach(['signs','houses','axes','bodies','aspects'] as $layer): if($layer==='aspects'&&!$wheelPairs)continue; ?>
<label><input type="checkbox" checked data-wheel-layer="<?=$layer?>"> <?=$layer==='bodies'?cms_h(cms_t('visualizer_sky_bodies')):$wheelText('layer_'.$layer)?></label>
<?php endforeach; ?>
</details>
<div class="astro-wheel-picker" data-wheel-picker>
<label hidden data-wheel-control><?=$wheelText('select')?>
<select data-wheel-select><option value=""><?=$wheelText('all')?></option></select></label>
<output data-wheel-reading aria-live="polite"></output>
<details class="astro-wheel-positions"><summary><?=cms_h(cms_t('visualizer_sky_bodies'))?></summary>
<ol><?php foreach($wheelPositions as $index=>$point): ?>
<li data-wheel-point="<?=1+$index?>"><span><?=$wheelBody($point['body'])?> · <?=cms_h(cms_t('zodiac_sign_'.$point['sign']))?> · λ <?=cms_h($point['longitude'])?>° · <?=cms_h(cms_t('astro_shared_house'))?> <?=(int)$point['house']?></span></li>
<?php endforeach; ?></ol></details>
<?php if($wheelPairs): ?>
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
<?php endforeach; ?></tbody></table></details>
<?php endif; ?></div>
<link rel="stylesheet" href="/templates/admin/assets/astrology/wheel-selection.css?v=8">
<script type="module" src="/templates/admin/assets/astrology/wheel-selection.js?v=8"></script>
