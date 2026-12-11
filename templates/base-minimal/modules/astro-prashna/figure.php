<?php
// SPDX-License-Identifier: MIT
$m=mod_astro_prashna__submitted($block['data']);
$t=static fn(string $k):string=>cms_h(cms_mt('astro-prashna',$k));
if($m['csrf']===null) {echo '<p>'.$t('chart_access').'</p>';return;}
?>
<form method="post" class="settings-fields" autocomplete="off" data-prashna-form>
<input type="hidden" name="prashna_block" value="<?=cms_h($block['id'])?>"><input type="hidden" name="csrf" value="<?=cms_h($m['csrf'])?>">
<?php foreach(['local_time'=>'datetime-local','zone'=>'text','offset'=>'text','latitude'=>'number','longitude'=>'number'] as $key=>$type): ?>
<label><?=$t($key)?> <input type="<?=$type?>" name="<?=$key?>" value="<?=cms_h($m['inputs'][$key])?>" <?=$key==='offset'?'placeholder="+03:00"':'required'?>
 <?=$key==='local_time'?'step="1"':''?> <?=$key==='latitude'?'min="-90" max="90" step="any"':''?> <?=$key==='longitude'?'min="-180" max="180" step="any"':''?>></label>
<?php endforeach; ?>
<button name="prashna_mode" value="chart"><?=$t('draw')?></button>
<?php if($m['rules']): ?><button name="prashna_mode" value="rules"><?=$t('rules')?></button><?php endif; ?>
<?php if($m['ai']): ?><button name="prashna_mode" value="ai"><?=$t('ai')?></button>
<button name="prashna_mode" value="extended"><?=cms_h(cms_t('reading_extended'))?></button><?php endif; ?>
</form>
<?php if($m['error']!==null): ?><p role="alert"><?=cms_h(cms_t($m['error']))?></p><?php endif; ?>
<?php $f=$m['figure'];if($f===null) return;
require_once dirname(__DIR__,4).'/system/core/visualizer/svg.php';
$style=json_decode(file_get_contents(dirname(__DIR__,3).'/admin/assets/astrology/chart-style.json'),true,512,JSON_THROW_ON_ERROR);
$palette=$style['diagram']+array_map(static fn(array $v):string=>$v['paper'],$style['elements']);
$sign=static fn(int $id):string=>cms_h(cms_visualizer_astro_sign_glyph($id).' '.$id);
?>
<p><?=$t('convention')?> · <time><?=cms_h($f['utc'])?></time> · <?=cms_h($f['provider'].' '.$f['version'])?></p>
<?php foreach($f['divisions'] as $name=>$division): ?>
<section data-prashna-division="<?=$name?>"><h3><?=$t(strtolower($name))?> · <?=$t('lagna')?> <?=$sign($division['asc_sign'])?></h3>
<?php foreach(['north','south'] as $layout):
$title=cms_mt('astro-prashna',strtolower($name)).' · '.cms_mt('astro-prashna',$layout);
if($layout==='south'): ?><details><summary><?=$t('south')?></summary><?php endif; ?>
<figure><?=cms_visualizer_svg(cms_visualizer_astro_division_scene($name,$division,$layout,$title,$palette))['svg']?>
<figcaption><?=cms_h($title)?></figcaption></figure>
<?php if($layout==='south'): ?></details><?php endif; endforeach; ?></section><?php endforeach; ?>
<table><thead><tr><th scope="col">№</th><th scope="col"><?=$t('body')?></th><th scope="col">D1</th><th scope="col">D9</th><th scope="col"><?=$t('house')?></th></tr></thead><tbody>
<?php foreach($f['positions'] as $i=>$row): ?><tr><th scope="row"><?=$i+1?></th><td><?=$t('body_'.$row['body'])?></td>
<td><?=$sign($row['sign'])?></td><td><?=$sign($row['navamsa'])?></td><td><?=$row['house']?></td></tr><?php endforeach; ?>
</tbody></table>
<?php require __DIR__.'/panchang.php';
if($r=$m['reading']): ?><section data-prashna-rules><h3><?=$t('rules')?></h3>
<p><?=$t('ruler_reading')?> · <?=$t('body_'.$r['ruler'])?> · <?=$t('house')?> <?=$r['ruler_house']?></p>
<p><?=$t('moon_reading')?> · <?=$t('house')?> <?=$r['moon_house']?></p>
<p><?=$t($r['moon_vargottama']?'moon_same':'moon_different')?> · D1 <?=$sign($r['moon_sign'])?> · D9 <?=$sign($r['moon_navamsa'])?></p></section><?php endif; ?>
<?php if($m['explanation']!==null): ?><p class="cms-preserve" data-prashna-ai><?=cms_h($m['explanation'])?></p><?php endif; ?>
<?php require dirname(__DIR__,2).'/common/reading-report.php'; ?>
