<?php
$m=$block['data'];$tr=static fn(string $k)=>cms_h(cms_mt('text-library',$k));$h='cms_h';$id=(int)$block['id'];
?>
<nav aria-label="<?=$tr('reader')?>"><a href="<?=$h($m['catalog_url'])?>"><?=$tr('catalog')?></a>
<?php if($m['work']): ?> · <a href="<?=$h($m['work_url'])?>"><?=$h($m['work']['title'])?></a><?php endif; ?>
<?php if($m['edition']): ?> · <a href="<?=$h($m['edition_url'])?>"><?=$h($m['edition']['title'])?></a><?php endif; ?>
<?php foreach($m['breadcrumbs'] as $crumb): ?> · <a href="<?=$h($crumb['url'])?>"><?=$h($crumb['label'])?></a><?php endforeach; ?></nav>
<form method="get" action="<?=$h($m['search_path'])?>" class="core-field-form">
<?php foreach(['tlc'=>$m['collection'],'tlw'=>$m['work']['id']??0,'tle'=>$m['edition']['id']??0] as $k=>$v): ?><input type="hidden" name="<?=$h($k.'_'.$id)?>" value="<?=$h($v)?>"><?php endforeach; ?>
<input type="hidden" name="lang" value="<?=$h(cms_locale())?>"><label><?=$tr('search')?><input type="search" name="tlq_<?=$id?>" value="<?=$h($m['q'])?>" maxlength="120" required></label><button><?=$tr('search')?></button></form>
<?php if($m['mode']==='missing'): ?><p><?=$tr('unavailable')?></p>
<?php elseif($m['mode']==='catalog'): ?>
<?php if(!$m['works']): ?><p><?=$tr('empty')?></p><?php endif; ?>
<ul class="base-sections base-sections-cards"><?php foreach($m['works'] as $w): ?><li><a href="<?=$h($w['url'])?>"><?=$h($w['title'])?></a><p><?=$tr('kind_'.$w['kind'])?> · <?=$h($w['author'])?></p><p class="cms-preserve"><?=$h($w['description'])?></p><small><?=$h($w['identifiers'])?></small></li><?php endforeach; ?></ul>
<?php elseif($m['mode']==='editions'): ?>
<h3><?=$tr('editions')?></h3><ul class="base-sections base-sections-list"><?php foreach($m['editions'] as $e): ?><li><a href="<?=$h($e['url'])?>"><?=$h($e['title'])?></a> · <?=$tr('kind_'.$e['kind'])?> · <?=$h($e['language'])?> · <?=$h($e['date_note'])?></li><?php endforeach; ?></ul>
<?php elseif($m['mode']==='search'): ?>
<?php if(!$m['hits']): ?><p><?=$tr('empty')?></p><?php endif; ?><ol><?php foreach($m['hits'] as $hit): ?><li><a href="<?=$h($hit['url'])?>"><?=$h($hit['work_title'].' · '.$hit['section']['label'])?></a><p class="cms-preserve"><?=$h($hit['excerpt'])?></p></li><?php endforeach; ?></ol>
<?php else: ?>
<?php if($m['sections']): ?><h3><?=$tr('sections')?></h3><ul class="base-sections base-sections-list"><?php foreach($m['sections'] as $s): ?><li><a href="<?=$h($s['url'])?>"><?=$h($s['reference'].' · '.$s['label'])?></a></li><?php endforeach; ?></ul><?php endif; ?>
<?php if($m['readings']): ?><h3><?=$tr('compare')?></h3><p><small><?=$tr('parallel_notice')?></small></p><div class="base-sections base-sections-cards">
<?php foreach($m['readings'] as $r): $e=$r['edition']; ?><article><h4><a href="<?=$h($r['url'])?>"><?=$h($e['title'])?></a></h4><p><small><?=$tr('kind_'.$e['kind'])?> · <?=$h($e['language'])?> · <?=$tr('relation_'.$r['relation'])?></small></p><h5><?=$h($r['section']['label'])?></h5>
<?php if($r['text']!==''): ?><div class="cms-preserve" lang="<?=$h($e['language'])?>"><?=$h($r['text'])?></div><?php endif; ?>
<?php foreach($r['files'] as $f): ?><figure><?php if(str_starts_with($f['mime'],'image/')): ?><a href="<?=$h($f['url'])?>"><img loading="lazy" src="<?=$h($f['url'])?>" alt="<?=$h($f['name'])?>"></a><?php elseif($f['mime']==='video/mp4'): ?><video controls preload="none" src="<?=$h($f['url'])?>"></video><?php elseif(str_starts_with($f['mime'],'audio/')): ?><audio controls preload="none" src="<?=$h($f['url'])?>"></audio><?php endif; ?><figcaption><a href="<?=$h($f['url'])?>"><?=$h($f['name'])?></a> · v<?=$h($f['version'])?> · <?=$h($f['mime'])?></figcaption></figure><?php endforeach; ?>
<?php if($r['unavailable_files']): ?><p><?=$tr('file_unavailable')?> (<?=$h($r['unavailable_files'])?>)</p><?php endif; ?>
<details><summary><?=$tr('source')?></summary><p class="cms-preserve"><?=$h($e['bibliography'])?></p><p><?=$h($e['date_note'].' · '.$e['contributor'].' · '.$e['license'])?></p><p class="cms-preserve"><?=$h($e['attribution'])?></p><?php if($e['source_url']!==''): ?><a href="<?=$h($e['source_url'])?>" rel="noreferrer"><?=$tr('source_url')?></a><?php endif; ?></details><p><small><?=$tr('citation')?>: <?=$h($r['citation'])?></small></p></article><?php endforeach; ?></div>
<?php if($m['mode']==='reader'&&!empty($m['private_note']['form']['allowed'])): $private=$m['private_note'];$form=$private['form'];$note=$private['note']; ?>
<details><summary><?=$tr('private_note')?></summary><p><small><?=$tr('note_help')?></small></p><form method="post" action="/block-action.php" class="core-field-form">
<input type="hidden" name="block_id" value="<?=$h($form['id'])?>"><input type="hidden" name="block_revision" value="<?=$h($form['revision'])?>"><input type="hidden" name="csrf" value="<?=$h($form['csrf'])?>"><input type="hidden" name="ui_language" value="<?=$h($form['lang'])?>">
<?php foreach($private['target'] as $k=>$v): ?><input type="hidden" name="<?=$h($k)?>" value="<?=$h($v)?>"><?php endforeach; ?>
<input type="hidden" name="note_revision" value="<?=$h($note['revision']??0)?>">
<label><?=$tr('private_note')?><textarea name="body" rows="5" maxlength="16384" required><?=$h($note['body']??'')?></textarea></label>
<button name="act" value="library_note_save"><?=cms_h(cms_t('save'))?></button><?php if($note): ?><button name="act" value="library_note_delete" formnovalidate><?=$tr('note_delete')?></button><?php endif; ?></form></details>
<?php endif; ?>
<?php if(!empty($m['ai_reading'])): $ai=$m['ai_reading'];$af=$ai['form']; ?>
<details><summary><?=$tr('ai_reading')?></summary><p><small><?=$tr('ai_scope_help')?></small></p>
<form method="post" action="/block-action.php" class="core-field-form">
<input type="hidden" name="act" value="library_ai_ask"><input type="hidden" name="block_id" value="<?=$h($af['id'])?>"><input type="hidden" name="block_revision" value="<?=$h($af['revision'])?>"><input type="hidden" name="csrf" value="<?=$h($af['csrf'])?>"><input type="hidden" name="ui_language" value="<?=$h($af['lang'])?>">
<?php foreach($ai['target'] as $k=>$v): ?><input type="hidden" name="<?=$h($k)?>" value="<?=$h($v)?>"><?php endforeach; ?>
<?php foreach(['comparison','offer','request_key'] as $k): ?><input type="hidden" name="<?=$h($k)?>" value="<?=$h($ai[$k])?>"><?php endforeach; ?>
<fieldset><legend><?=$tr('ai_sources')?></legend><?php foreach($ai['options'] as $o): ?><label><input type="checkbox" name="source_ids[]" value="<?=$h($o['id'])?>"> <?=$h($o['title'])?> · <?=$tr('relation_'.$o['relation'])?> · <?=$tr('ai_text_pages')?> <?=$h($o['pages'])?></label><?php endforeach; ?></fieldset>
<label><?=$tr('ai_text_page')?><input type="number" name="text_page" min="1" value="1" required></label>
<label><?=$tr('ai_question')?><textarea name="question" rows="4" maxlength="8192" required></textarea></label>
<label><input type="checkbox" name="ai_consent" value="1" required> <?=$tr('ai_consent')?></label>
<button type="submit"><?=$tr('ai_ask')?></button></form></details>
<?php endif; ?>
<?php if(isset($m['ai_result'])): $ar=$m['ai_result']; ?>
<section><h3><?=$tr('ai_reading')?></h3><p class="cms-preserve"><?=$h($ar['question'])?></p>
<?php if($ar['result']===null): ?><p><?=$tr(in_array($ar['phase'],['started','claimed'],true)?'ai_pending':'ai_failed')?></p>
<?php elseif(!$ar['result']['supported']): ?><p><?=$tr('ai_insufficient')?></p>
<?php else: ?><p class="cms-preserve"><?=$h($ar['result']['answer'])?></p><h4><?=$tr('ai_sources')?></h4><ol><?php foreach($ar['result']['sources'] as $source): ?><li><a href="<?=$h($source['url'])?>"><?=$h($source['citation'])?></a> · <?=$tr('ai_text_page')?> <?=$h($source['page'])?>/<?=$h($source['pages'])?> · <?=$h($source['quote_start'])?>–<?=$h($source['quote_end'])?><blockquote class="cms-preserve"><?=$h($source['evidence'])?></blockquote></li><?php endforeach; ?></ol><?php endif; ?></section>
<?php endif; ?>
<nav aria-label="<?=$tr('compare')?>"><?php foreach(['compare_previous'=>'previous','compare_next'=>'next'] as $k=>$label): if($m[$k]): ?><a href="<?=$h($m[$k])?>"><?=$tr($label)?></a> <?php endif; endforeach; ?></nav><?php endif; endif; ?>
