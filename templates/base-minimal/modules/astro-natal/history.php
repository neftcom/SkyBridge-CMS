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
