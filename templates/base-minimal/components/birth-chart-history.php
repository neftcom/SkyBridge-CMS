<?php $history=$m['history'];$analysis=$m['tab']==='analysis';$ref=$m['reference'];
if(isset($m['archive_href'])): ?><a href="<?=cms_h($m['archive_href'])?>"><?=cms_h(cms_mt('astro-calculations','archive_title'))?></a><?php endif;
if(!$history['items']): ?><p><?=$t('empty_history')?></p><?php else: ?>
<?php if($analysis): ?><p><?=$t($ref?'choose_second':'choose_first')?></p><?php endif; ?>
<ul><?php foreach($history['items'] as $entry):
$id=$entry['id'];$extra=['natal_id'=>$id];if($analysis&&$ref!==null&&$id!==$ref) $extra=['natal_id'=>$ref,'natal_other'=>$id]; ?>
<li><a href="<?=$url($m['tab'],$extra)?>" data-saved-chart="<?=cms_h($id)?>"><?=cms_h($entry['moment'])?> · <?=cms_h(gmdate('Y-m-d H:i:s',(int)$entry['created_at']))?> UTC</a></li>
<?php endforeach; ?></ul>
<?php foreach([-1,1] as $shift): $next=$history['number']+$shift;if($next<1||$next>$history['pages'])continue; ?>
<a href="<?=$url($m['tab'],['natal_page'=>$next]+($ref?['natal_id'=>$ref]:[]))?>"><?=cms_h($next)?> / <?=cms_h($history['pages'])?></a>
<?php endforeach; endif; ?>
<?php if($c=$m['comparison']): ?><table data-natal-comparison><caption><?=$t('tab_analysis')?></caption><thead><tr>
<th></th><th><?=cms_h($m['figure']['utc'])?></th><th><?=cms_h($c['utc'])?></th><th><?=$t('change')?></th></tr></thead><tbody>
<?php foreach($c['rows'] as $row): ?><tr><th scope="row"><?=$planet($row['body'])?></th>
<?php foreach(['before','after'] as $col): ?><td><?=cms_h($row[$col]['longitude'])?>° · <?=$t('house')?> <?=cms_h($row[$col]['house'])?></td><?php endforeach; ?>
<td><?=cms_h($row['delta'])?>°</td></tr><?php endforeach; ?></tbody></table><?php endif; ?>

<?php if($ref!==null&&$m['figure']!==null&&$m['rules']): ?>
<form method="post" class="settings-fields" data-saved-reading>
<input type="hidden" name="natal_block" value="<?=cms_h($block['id'])?>">
<input type="hidden" name="csrf" value="<?=cms_h($m['csrf'])?>">
<input type="hidden" name="natal_saved" value="<?=cms_h($ref)?>">
<?php if($c!==null): ?>
<input type="hidden" name="natal_other" value="<?=cms_h($c['id'])?>">
<button name="natal_mode" value="compare"><?=cms_h(cms_t('reading_compare'))?></button>
<?php else: ?>
<button name="natal_mode" value="rules"><?=$t('rules')?></button>
<?php if($m['ai']): ?><button name="natal_mode" value="ai"><?=$t('ai')?></button>
<button name="natal_mode" value="extended"><?=cms_h(cms_t('reading_extended'))?></button><?php endif; ?>
<?php endif; ?></form><?php endif; ?>
<?php if(isset($c['guides'])): ?><section data-comparison-guides><h3><?=cms_h(cms_t('reading_compare'))?></h3>
<?php foreach($c['guides'] as $guide): ?><details <?=$guide['changed']?'open':''?>>
<summary><?=cms_h($guide['title'])?> · <?=cms_h(cms_t($guide['changed']?'reading_values_changed':'theme_manifest_unchanged'))?></summary>
<dl><?php foreach(['before'=>$m['figure']['utc'],'after'=>$c['utc']] as $column=>$moment): $facts=$guide[$column];
    $location=$column==='before'?$m['inputs']:$c['inputs'];
    $place=$location['place']?:implode(', ',[$location['latitude'],$location['longitude']]); ?>
<dt><time><?=cms_h($moment)?></time> · <?=cms_h($place)?></dt><dd><?php require $comparisonFile; ?></dd>
<?php endforeach; ?></dl></details><?php endforeach; ?></section><?php endif; ?>
