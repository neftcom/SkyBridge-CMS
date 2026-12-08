<?php
$archiveLink=static fn(array $p): string=>$url.'&'.http_build_query($p,'','&',PHP_QUERY_RFC3986);
?>
<h3><?=$t('archive_title')?></h3>
<p><?=$t('archive_help')?></p>
<?php if($archive['items']): ?><table><thead><tr><th><?=$t('archive_label')?></th><th><?=$t('created_utc')?></th><th><?=$t('archive_actions')?></th></tr></thead><tbody>
<?php foreach($archive['items'] as $row): ?><tr>
<th scope="row"><a href="<?=$h($archiveLink(['chart'=>$row['id'],'p'=>$archive['number']]))?>"><?=$row['label']===''?$t('unnamed_chart'):$h($row['label'])?></a></th>
<td><?=$h(gmdate('Y-m-d H:i:s',(int)$row['created_at']))?></td>
<td><a href="<?=$h($archiveLink(['download'=>'json','chart'=>$row['id']]))?>"><?=$t('export_json')?></a></td>
</tr><?php endforeach; ?></tbody></table>
<?php if($archive['pages']>1): ?><nav aria-label="<?=$t('archive_title')?>"><?php foreach(cms_block_page_links($archive['number'],$archive['pages'],static fn(int $p)=>$archiveLink(['p'=>$p])) as $n=>$href): ?><a href="<?=$h($href)?>" <?=$n===$archive['number']?'aria-current="page"':''?>><?=$h($n)?></a> <?php endforeach; ?></nav><?php endif; ?>
<?php else: ?><p><?=$t('archive_empty')?></p><?php endif; ?>
<?php if($selected!==null): ?>
<h3><?=$selected['label']===''?$t('unnamed_chart'):$h($selected['label'])?></h3>
<p><a href="<?=$h($archiveLink(['download'=>'json','chart'=>$selected['id']]))?>"><?=$t('export_json')?></a> · <?=$t('export_privacy')?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="rename"><input type="hidden" name="chart" value="<?=$h($selected['id'])?>"><input type="hidden" name="revision" value="<?=$h($selected['revision'])?>">
<label><?=$t('archive_label')?><input name="label" value="<?=$h($selected['label'])?>" maxlength="256"></label><button type="submit"><?=$t('rename_chart')?></button>
</form>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="delete"><input type="hidden" name="chart" value="<?=$h($selected['id'])?>"><input type="hidden" name="revision" value="<?=$h($selected['revision'])?>">
<label><input type="checkbox" name="confirm_delete" value="1" required> <?=$t('delete_privacy')?></label><button type="submit"><?=$t('delete_chart')?></button>
</form>
<?php endif; ?>
