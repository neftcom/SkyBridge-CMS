<?php
require_once dirname(__DIR__,3).'/system/core/theme-contract.php';
$m=$block['data'];$view=cms_theme_content_view($m);
$part=cms_theme_content_file(dirname(__DIR__),$view);
if ($part===null) {cms_theme_render_block(dirname(__DIR__),['id'=>$block['id'],'view'=>'unavailable','data'=>['title'=>$m['title']??'']]);return;}
if (in_array($view,['component','form'],true)) {require $part;return;}
$form=$m['form'];
?>
<section class="cms-block cms-view-<?=cms_h($view)?>" id="block-<?=cms_h($block['id'])?>">
<h2><?=cms_h($m['title'])?></h2>
<?php if($m['feeds']??[]): ?><p class="cms-feed-links"><?php foreach($m['feeds'] as $format=>$href): ?><a href="<?=cms_h($href)?>" type="<?=$format==='rss'?'application/rss+xml':'application/feed+json'?>"><?=cms_h($format==='rss'?'RSS':'JSON Feed')?></a> <?php endforeach; ?></p><?php endif; ?>
<?php if($m['notice']!==''): ?><p role="status"><?=cms_h($m['notice'])?></p><?php endif; ?>
<?php if($m['detail']): ?><p><a href="<?=cms_h($m['back'])?>">← <?=cms_h(cms_t('previous'))?></a></p><?php endif; ?>
<?php if(!empty($m['browse']['invalid'])): ?><p role="alert"><?=cms_h(cms_t('material_filter_invalid'))?></p><?php endif; ?>
<?php if(!$m['detail']&&!empty($m['browse'])): $b=$m['browse'];$id=(int)$block['id']; ?>
<form method="get" action="<?=cms_h($b['path'].'#block-'.$id)?>" class="cms-content-filters">
<?php foreach($b['keep'] as $name=>$value): ?><input type="hidden" name="<?=cms_h($name)?>" value="<?=cms_h($value)?>"><?php endforeach; ?>
<?php foreach(['mc'=>['categories','category','material_category'],'mf'=>['fields','field','material_metadata']] as $prefix=>[$options,$key,$label]): if(!$b[$options]) continue; ?>
<label><?=cms_h(cms_t($label))?> <select name="<?=$prefix.'_'.$id?>"><option value=""><?=cms_h(cms_t('all'))?></option><?php foreach($b[$options] as $k=>$label): ?><option value="<?=cms_h($k)?>"<?=$k===$b['input'][$key]?' selected':''?>><?=cms_h($label)?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
<?php if($b['fields']): ?><label><?=cms_h(cms_t('material_filter_value'))?> <input name="mv_<?=$id?>" value="<?=cms_h($b['input']['value'])?>"></label><small><?=cms_h(cms_t('material_filter_hint'))?></small><?php endif; ?>
<button type="submit"><?=cms_h(cms_t('material_filter_apply'))?></button> <a href="<?=cms_h($b['reset'].'#block-'.$id)?>"><?=cms_h(cms_t('material_filter_reset'))?></a>
</form>
<?php foreach($b['choices']??[] as $key=>$options): ?>
<details class="cms-filter-choices"><summary><?=cms_h($b['fields'][$key])?> · <?=cms_h(cms_t('material_filter_value'))?></summary><ul>
<?php foreach($options as $value=>$option): ?><li><a href="<?=cms_h($option['href'])?>"<?=($b['input']['field']===$key&&$b['input']['value']===$value)?' aria-current="true"':''?>><?=cms_h($option['label'])?></a></li><?php endforeach; ?>
</ul></details>
<?php endforeach; ?>
<?php endif; ?>
<?php if(!$m['items']): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<?php $flags=$m['flags'];$layout=$m['layout'];$scroll=$m['detail']?'pages':$layout['navigation']; ?>
<div class="cms-content-window cms-content-window-<?=cms_h($scroll)?> cms-content-height-<?=cms_h($layout['scroll_height'])?>"<?php if($scroll!=='pages'): ?> tabindex="0" role="region" aria-label="<?=cms_h($m['title'])?>"<?php endif; ?>>
<?php require $part; ?></div>
<?php if(!$m['detail']) require __DIR__.'/pagination.php'; ?>
<?php require __DIR__.'/content/submission.php'; ?>
<?php require __DIR__.'/content/discussion.php'; ?>
</section>
