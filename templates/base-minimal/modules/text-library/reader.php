<?php
$m=$block['data'];$tr=static fn(string $k)=>cms_h(cms_mt('text-library',$k));$h='cms_h';$id=(int)$block['id'];
$languageName=static fn(string $tag)=>cms_mt('text-library','lang_'.$tag,cms_ui_languages()[$tag]??$tag);
?>
<?php if(!empty($m['collections'])): ?><nav class="text-library-collections" aria-label="<?=$tr('collections')?>"><a href="<?=$h($m['catalog_url'])?>" <?=$m['collection']===''?'aria-current="page"':''?>><?=$tr('all_works')?></a>
<?php foreach($m['collections'] as $c): ?><a href="<?=$h($c['url'])?>" <?=$c['selected']?'aria-current="page"':''?>><?=$h($c['label'])?></a><?php endforeach; ?></nav><?php endif; ?>
<nav aria-label="<?=$tr('reader')?>"><a href="<?=$h($m['catalog_url'])?>"><?=$tr('catalog')?></a>
<?php if($m['work']): ?> · <a href="<?=$h($m['work_url'])?>"><?=$h($m['work']['title'])?></a><?php endif; ?>
<?php if($m['edition']): ?> · <a href="<?=$h($m['edition_url'])?>"><?=$h($m['edition']['title'])?></a><?php endif; ?>
<?php foreach($m['breadcrumbs'] as $crumb): ?> · <a href="<?=$h($crumb['url'])?>"><?=$h($crumb['label'])?></a><?php endforeach; ?></nav>
<form method="get" action="<?=$h($m['search_path'])?>" class="core-field-form">
<?php foreach(['tlc'=>$m['collection'],'tlw'=>$m['work']['id']??0,'tle'=>$m['edition']['id']??0] as $k=>$v): ?><input type="hidden" name="<?=$h($k.'_'.$id)?>" value="<?=$h($v)?>"><?php endforeach; ?>
<input type="hidden" name="lang" value="<?=$h(cms_locale())?>"><label><?=$tr('search')?><input type="search" name="tlq_<?=$id?>" value="<?=$h($m['q'])?>" maxlength="120" required></label><button><?=$tr('search')?></button></form>
<?php if(!empty($m['research'])): $study=$m['research'];$sf=$study['form'];$sel=$study['selected']; ?>
<section class="base-sections">
<details<?=$sel!==null?' open':''?>><summary><?=$tr('research_title')?></summary><p><small><?=$tr('research_help')?></small></p>
<?php if($study['ready']): ?>
<form method="post" action="/block-action.php" class="core-field-form">
<input type="hidden" name="act" value="library_research_start"><input type="hidden" name="block_id" value="<?=$h($sf['id'])?>"><input type="hidden" name="block_revision" value="<?=$h($sf['revision'])?>"><input type="hidden" name="csrf" value="<?=$h($sf['csrf'])?>"><input type="hidden" name="ui_language" value="<?=$h($sf['lang'])?>">
<input type="hidden" name="collection" value="<?=$h($study['collection'])?>"><input type="hidden" name="offer" value="<?=$h($study['offer'])?>"><input type="hidden" name="request_key" value="<?=$h($study['request_key'])?>">
<label><?=$tr('research_scope')?><select name="scope_work"><?php if($study['work']): ?><option value="<?=$h($study['work'])?>"><?=$h($study['work_title'])?></option><?php endif; ?><option value="0"><?=$tr('research_all')?><?php if($study['collection']!==''): ?> · <?=$h($study['collection'])?><?php endif; ?></option></select></label>
<label><?=$tr('ai_question')?><textarea name="question" rows="4" maxlength="8192" required></textarea></label>
<label><input type="checkbox" name="research_consent" value="1" required> <?=$tr('research_consent')?></label><button type="submit"><?=$tr('research_start')?></button>
</form><?php else: ?><p><?=$tr('research_unavailable')?></p><?php endif; ?>
<?php if($study['studies']['items']): ?><h3><?=$tr('research_history')?></h3><ul><?php foreach($study['studies']['items'] as $item): ?><li><a href="<?=$h($item['url'])?>"><?=$h($item['question'])?></a> · <?=$tr((int)$item['finished']===1?'research_finished':'research_open')?></li><?php endforeach; ?></ul>
<nav><?php foreach($study['studies']['links'] as $number=>$url): ?><a href="<?=$h($url)?>"><?=$h($number)?></a> <?php endforeach; ?></nav><?php endif; ?>
<?php if($sel!==null): ?>
<h3><?=$h($sel['question'])?></h3><p><?=$tr('research_scope')?>: <?=$sel['work']?'#'.$h($sel['work']):$tr('research_all')?><?php if($sel['collection']!==''): ?> · <?=$h($sel['collection'])?><?php endif; ?></p>
<p><?=$tr($sel['finished']?'research_finished':(in_array($sel['phase'],['started','claimed'],true)?'ai_pending':($sel['can_step']?'research_open':'research_stale')))?></p>
<?php if($sel['can_step']): ?><form method="post" action="/block-action.php">
<input type="hidden" name="act" value="library_research_step"><input type="hidden" name="block_id" value="<?=$h($sf['id'])?>"><input type="hidden" name="block_revision" value="<?=$h($sf['revision'])?>"><input type="hidden" name="csrf" value="<?=$h($sf['csrf'])?>"><input type="hidden" name="study" value="<?=$h($sel['id'])?>"><input type="hidden" name="study_revision" value="<?=$h($sel['revision'])?>"><input type="hidden" name="request_key" value="<?=$h(bin2hex(random_bytes(16)))?>"><input type="hidden" name="ui_language" value="<?=$h($sf['lang'])?>"><button type="submit"><?=$tr('research_step')?></button></form><?php endif; ?>
<?php if($sel['findings']['items']): ?><h3><?=$tr('research_findings')?></h3><ol><?php foreach($sel['findings']['items'] as $f): $source=$f['source']; ?><li><p class="cms-preserve"><?=$h($f['observation'])?></p><blockquote class="cms-preserve"><?=$h($f['evidence'])?></blockquote><a href="<?=$h($f['url'])?>"><?=$h($source['title'].' · '.$source['reference'].' [E'.$source['edition'].':'.$source['edition_revision'].' / S'.$source['section'].':'.$source['section_revision'].' / M'.$source['entry_revision'].']')?></a> · <?=$tr('ai_text_page')?> <?=$h($f['page'])?>/<?=$h($source['pages'])?> · <?=$h($f['start'])?>–<?=$h($f['end'])?></li><?php endforeach; ?></ol>
<nav><?php foreach($sel['findings']['links'] as $number=>$url): ?><a href="<?=$h($url)?>"><?=$h($number)?></a> <?php endforeach; ?></nav><?php endif; ?>
<form method="post" action="/block-action.php" class="core-field-form">
<input type="hidden" name="block_id" value="<?=$h($sf['id'])?>"><input type="hidden" name="block_revision" value="<?=$h($sf['revision'])?>"><input type="hidden" name="csrf" value="<?=$h($sf['csrf'])?>"><input type="hidden" name="study" value="<?=$h($sel['id'])?>"><input type="hidden" name="study_revision" value="<?=$h($sel['revision'])?>"><input type="hidden" name="ui_language" value="<?=$h($sf['lang'])?>">
<label><input type="checkbox" name="confirm" value="1" required> <?=$tr('research_delete_confirm')?></label>
<?php if(in_array($sel['phase'],['started','claimed'],true)): ?><button name="act" value="library_research_abandon"><?=$tr('research_abandon')?></button><?php endif; ?><button name="act" value="library_research_delete"><?=$tr('research_delete')?></button></form>
<?php endif; ?></details></section><?php endif; ?>
<?php if($m['mode']==='missing'): ?><p><?=$tr('unavailable')?></p>
<?php elseif($m['mode']==='catalog'): ?>
<?php if(!$m['works']): ?><p><?=$tr('empty')?></p><?php endif; ?>
<ul class="base-sections base-sections-cards"><?php foreach($m['works'] as $w): ?><li><a href="<?=$h($w['url'])?>"><?=$h($w['title'])?></a><p><?=$tr('kind_'.$w['kind'])?> · <?=$h($w['author'])?></p><?php if(!empty($w['collection_label'])): ?><p><?=$h($w['collection_label'])?></p><?php endif; ?><p class="cms-preserve"><?=$h($w['description'])?></p><small><?=$h($w['identifiers'])?></small></li><?php endforeach; ?></ul>
<?php elseif($m['mode']==='editions'): ?>
<h3><?=$tr('editions')?></h3><ul class="base-sections base-sections-list"><?php foreach($m['editions'] as $e): ?><li><a href="<?=$h($e['url'])?>"><?=$h($e['title'])?></a> · <?=$tr('kind_'.$e['kind'])?> · <?=$h($languageName($e['language']))?> · <?=$h($e['date_note'])?></li><?php endforeach; ?></ul>
<?php elseif($m['mode']==='search'): ?>
<?php if(!$m['hits']): ?><p><?=$tr('empty')?></p><?php endif; ?><ol><?php foreach($m['hits'] as $hit): ?><li><a href="<?=$h($hit['url'])?>"><?=$h($hit['work_title'].' · '.$hit['section']['label'])?></a><p class="cms-preserve"><?=$h($hit['excerpt'])?></p></li><?php endforeach; ?></ol>
<?php else: ?>
<?php if($m['sections']): ?><h3><?=$tr('sections')?></h3><ul class="base-sections base-sections-list"><?php foreach($m['sections'] as $s): ?><li><a href="<?=$h($s['url'])?>"><?=$h($s['reference'].' · '.$s['label'])?></a></li><?php endforeach; ?></ul><?php endif; ?>
<?php if($m['readings']): ?><h3><?=$tr('compare')?></h3><p><small><?=$tr('parallel_notice')?></small></p><div class="base-sections base-sections-cards">
<?php foreach($m['readings'] as $r): $e=$r['edition']; ?><article><h4><a href="<?=$h($r['url'])?>"><?=$h($e['title'])?></a></h4><p><small><?=$tr('kind_'.$e['kind'])?> · <?=$h($languageName($e['language']))?> · <?=$tr('relation_'.$r['relation'])?></small></p><h5><?=$h($r['section']['label'])?></h5>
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
