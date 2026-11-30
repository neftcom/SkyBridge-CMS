<?php
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
$h='cms_h';$t=static fn($key)=>cms_h(cms_t($key));
$maxCount=$search['limits']['count']??1;
$providerLabel=static fn($id)=>sps_ai_profile_providers()[$id]['label']??'—';
$canRead=$secure&&$search!==null&&$fetch!==null&&($state['access']??null)===$search&&$search['destination']===$fetch['destination'];
?>
<section class="content">
<h2><?=$t('ai_research')?></h2>
<p><?=$t('research_notice')?></p>
<?php if($message!==''): ?><p role="alert"><?=$h($message)?></p><?php endif; ?>
<?php if($search===null||$fetch===null): ?><p><?=$t('research_unavailable')?> <a href="core.php?view=ai_connections#ai-permissions"><?=$t('ai_connections')?></a></p><?php endif; ?>
<form method="post" action="core.php?view=ai_research" class="settings-fields">
<?=sps_admin_csrf_input()?><input type="hidden" name="stamp" value="<?=$h($search['stamp']??'')?>">
<label><?=$t('research_query')?> <input name="query" value="<?=$h($state['query']??'')?>" required></label>
<label><?=$t('research_count')?> <input type="number" name="count" min="1" max="<?=$h($maxCount)?>" value="<?=min(10,$maxCount)?>" required></label>
<label><input type="checkbox" name="consent" value="1" required> <?=$t('research_consent')?> · <?=$h($providerLabel($search['provider']??''))?></label>
<button name="action" value="search"<?=$secure&&$search!==null?'':' disabled'?>><?=$t('search')?></button>
</form>
<?php if($state!==null): ?>
<h3><?=$t('research_results')?> · <?=count($state['results'])?> · <?=$h($providerLabel($state['provider']??''))?></h3>
<?php if($state['omitted']): ?><p><?=$t('research_omitted')?>: <?=$h($state['omitted'])?></p><?php endif; ?>
<?php if($state['results']): ?>
<form method="post" action="core.php?view=ai_research" class="settings-fields">
<?=sps_admin_csrf_input()?><input type="hidden" name="revision" value="<?=$h($state['revision'])?>"><input type="hidden" name="stamp" value="<?=$h($fetch['stamp']??'')?>">
<?php foreach($state['results'] as $i=>$item): ?>
<article><label><input type="radio" name="source" value="<?=$i?>" required<?=$canRead?'':' disabled'?>> <strong><?=$h($item['title']?:$item['url'])?></strong></label>
<p><a href="<?=$h($item['url'])?>" rel="noopener noreferrer" target="_blank"><?=$h($item['url'])?></a> · <?=$h($item['site'])?> <?=$h($item['date'])?></p>
<p><?=$h($item['snippet'])?></p>
<?php if($item['summary']!==''): ?><details><summary><?=$t('research_summary')?></summary><p><?=$h($item['summary'])?></p></details><?php endif; ?>
</article>
<?php endforeach; ?>
<label><input type="checkbox" name="consent" value="1" required> <?=$t('research_consent')?> · <?=$h($providerLabel($fetch['provider']??''))?></label>
<button name="action" value="fetch"<?=$canRead?'':' disabled'?>><?=$t('research_read')?></button>
<?php if(!$canRead): ?><p><?=$t('research_repeat')?></p><?php endif; ?>
</form>
<?php endif; ?>
<?php if(isset($state['page'])): $page=$state['page']; ?>
<h3><?=$t('research_page')?> · <?=$h($page['title'])?></h3>
<p><a href="<?=$h($page['url'])?>" rel="noopener noreferrer" target="_blank"><?=$h($page['url'])?></a></p>
<textarea rows="16" readonly aria-label="<?=$t('research_page')?>"><?=$h($page['content'])?></textarea>
<?php endif; ?>
<form method="post" action="core.php?view=ai_research"><?=sps_admin_csrf_input()?> <button name="action" value="clear"<?=$secure?'':' disabled'?>><?=$t('research_clear')?></button></form>
<?php endif; ?>
</section>
