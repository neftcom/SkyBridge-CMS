<?php
$workspace=$vm['module_workspace'];$entry=$workspace['entry'];$section=$workspace['section'];
$sectionUrl=static fn(string $id,int $number=1):string=>cms_ui_path('/account.php?'.http_build_query(
    ['tab'=>'module','module'=>$entry['module'],'section'=>$id]+($number>1?['number'=>$number]:[])));
?>
<div class="account-module-<?=cms_h($entry['layout'])?>">
<?php if(count($entry['sections'])>1): ?><nav class="base-account-tabs" data-module-sections aria-label="<?=cms_h($entry['title'])?>">
<?php foreach($entry['sections'] as $id=>$spec): ?><a href="<?=cms_h($sectionUrl($id))?>"<?=$id===$section?' aria-current="page"':''?>><?=cms_h(cms_mt($entry['module'],$spec['label']))?></a><?php endforeach; ?>
</nav><?php endif; ?><div class="account-module-body">
<?php if(isset($workspace['block'])): cms_theme_render_block(sps_site_template_root($Config->template),$workspace['block']);
else: $panel=$workspace['panel']; ?>
<?php if(!empty($panel['links'])): ?><ul><?php foreach($panel['links'] as $link): ?>
<li><a href="<?=cms_h($link['href'])?>"><?=cms_h($link['title'])?></a></li><?php endforeach; ?></ul><?php endif; ?>
<?php if(!empty($panel['rows'])): ?><table data-account-report><caption><?=cms_h(cms_mt($entry['module'],$entry['sections'][$section]['label']))?></caption>
<thead><tr><?php foreach($panel['columns'] as $label): ?><th scope="col"><?=cms_h($label)?></th><?php endforeach; ?></tr></thead>
<tbody><?php foreach($panel['rows'] as $row): ?><tr><?php foreach($row as $value): ?><td><?=cms_h($value)?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
<?php elseif(!empty($panel['empty'])): ?><p><?=cms_h($panel['empty'])?></p><?php endif; ?>
<?php foreach([-1,1] as $shift): $next=($panel['number']??1)+$shift;if($next<1||$next>($panel['pages']??1)) continue; ?>
<a href="<?=cms_h($sectionUrl($section,$next))?>"><?=cms_h($next)?> / <?=cms_h($panel['pages'])?></a><?php endforeach; endif; ?>
</div></div>
