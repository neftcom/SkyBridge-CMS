<?php
$tab=$v==='access'?'rights':$vm['account_tab'];
$tabs=['stats'=>'users_stats','rights'=>'users_rights','search'=>'search','manage'=>'management','list'=>'list'];
$url=static fn(array $params): string=>'core.php?'.http_build_query(['view'=>'accounts']+$params);
?>
<nav class="panel-tabs" aria-label="<?=$h($tr('accounts'))?>">
<?php foreach($tabs as $id=>$key): ?><a href="<?=$h($id==='rights'?'core.php?view=access':$url(['tab'=>$id]))?>" <?=$tab===$id?'aria-current="page"':''?>><?=$h($tr($key))?></a><?php endforeach; ?>
</nav>
<?php if($tab==='rights'): require dirname(__DIR__).'/access.php';
elseif($tab==='manage'):
    if(!empty($vm['missing_account'])): ?><p role="alert"><?=$h($tr('empty'))?></p><?php else: require __DIR__.'/account-edit.php'; endif;
elseif($tab==='stats'): $stats=$vm['stats']; ?>
<form method="get" class="core-inline"><?=cms_field_hidden(['view'=>'accounts','tab'=>$tab])?>
<label><?=$h($tr('users_days'))?> <?=cms_field_select('days',array_combine([1,7,30],[1,7,30]),(string)$stats['days'])?></label><button><?=$h($tr('material_filter_apply'))?></button></form>
<dl class="module-info"><?php foreach(['total'=>'users_total','active'=>'users_active_sessions','recent'=>'users_new_period'] as $key=>$label): ?><dt><?=$h($tr($label))?></dt><dd><?=(int)$stats[$key]?></dd><?php endforeach; ?></dl>
<h2><?=$h($tr('users_birthdays'))?></h2>
<?php if(!$stats['birthdays']): ?><p><?=$h($tr('empty'))?></p><?php else: ?><ul class="panel-list"><?php foreach($stats['birthdays'] as $a): ?><li><a href="<?=$h($url(['tab'=>'manage','account_open'=>$a['id']]))?>"><?=$h($a['login'])?></a> · <?=$h(substr($a['day'],3).'.'.substr($a['day'],0,2))?></li><?php endforeach; ?></ul><?php endif; ?>
<?php else: $dir=$vm['directory'];$search=$tab==='search';$columns=['login'=>'username','email'=>'email','created'=>'users_created']; ?>
<form method="get" class="core-inline"><?=cms_field_hidden(['view'=>'accounts','tab'=>$tab])?>
<?php if($search): ?><label><?=$h($tr('users_lookup'))?><input type="search" name="q" value="<?=$h($dir['q'])?>" required></label><?php endif; ?>
<label><?=$h($tr('material_order'))?> <?=cms_field_select('order',array_map($tr,$columns),$dir['order'])?></label>
<label><?=$h($tr('users_direction'))?> <?=cms_field_select('dir',['asc'=>$tr('content_sort_asc'),'desc'=>$tr('content_sort_desc')],$dir['direction'])?></label>
<button><?=$h($tr($search?'find':'material_filter_apply'))?></button></form>
<?php if($dir['items']): ?><div class="table-scroll"><table class="tables"><thead><tr><?php foreach($columns as $label): ?><th scope="col"><?=$h($tr($label))?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($dir['items'] as $a): ?><tr><td><a href="<?=$h($url(['tab'=>'manage','account_open'=>$a['id']]))?>"><?=$h($a['login'])?></a></td><td><?=$h($a['email'])?></td><td><?=gmdate('Y-m-d',(int)$a['created_at'])?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if($dir['pages']>1): ?><nav class="core-inline" aria-label="<?=$h($tr('pages'))?>"><?php foreach(['previous'=>-1,'next'=>1] as $key=>$step): $p=$dir['page']+$step;if($p<1||$p>$dir['pages'])continue; ?><a href="<?=$h($url(['tab'=>$tab,'order'=>$dir['order'],'dir'=>$dir['direction'],'q'=>$dir['q'],'p'=>$p]))?>"><?=$h($tr($key))?></a><?php endforeach; ?><small><?=$dir['page']?> / <?=$dir['pages']?></small></nav><?php endif; ?>
<?php elseif(!$search||$dir['q']!==''): ?><p><?=$h($tr('empty'))?></p><?php endif; endif; ?>
