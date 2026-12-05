<?php
require_once dirname(__DIR__,3).'/system/core/theme-fields.php';
$m=$block['data'];$view=cms_theme_content_view($m);
$part=cms_theme_content_file(dirname(__DIR__),$view,$block['display_variant']??null);
if ($part===null) {cms_theme_render_block(dirname(__DIR__),['id'=>$block['id'],'view'=>'unavailable','data'=>['title'=>$m['title']??'']]);return;}
if (in_array($view,['component','form'],true)) {require $part;return;}
$form=$m['form'];
?>
<section class="cms-block cms-view-<?=cms_h($view)?><?=($block['display_variant']??null)==='compact'?' cms-density-compact':''?>" id="block-<?=cms_h($block['id'])?>">
<?php if($block['heading_visible']??true): ?><h2><?=cms_h($m['title'])?></h2><?php endif; ?>
<?php if($view!=='forum'&&!empty($m['subforums'])): ?><nav aria-label="<?=cms_h(cms_t('forum_subforums'))?>"><ul><?php foreach($m['subforums'] as $group): ?><li><a href="<?=cms_h($group['href'])?>"><?=$group['parent']?'↑ ':''?><?=cms_h($group['title'])?></a></li><?php endforeach; ?></ul></nav><?php endif; ?>
<?=cms_theme_feature($m,$view,$block,'feed_links')?>
<?php if($m['notice']!==''): ?><p role="status"><?=cms_h($m['notice'])?></p><?php endif; ?>
<?php if($m['detail']): ?><p><a href="<?=cms_h($m['back'])?>">← <?=cms_h($m['title'])?></a></p><?php endif; ?>
<?php $filters=cms_theme_feature($m,$view,$block,'filters');
if (trim($filters)!==''&&($block['display_variant']??null)==='compact'):
    $filterInput=$m['browse']['input']??[];
    $expanded=!empty($m['browse']['invalid'])||($filterInput['category']??'')!==''||($filterInput['field']??'')!=='';
?><details class="cms-filter-panel"<?=$expanded?' open':''?>><summary><?=cms_h(cms_t('output_filters'))?></summary><?=$filters?></details>
<?php else: ?><?=$filters?><?php endif; ?>
<?php if(!$m['items']&&($view!=='forum'||$m['detail'])): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; ?>
<?php $flags=$m['flags'];$layout=$m['layout'];$scroll=$m['detail']?'pages':$layout['navigation']; ?>
<div class="cms-content-window cms-content-window-<?=cms_h($scroll)?> cms-content-height-<?=cms_h($layout['scroll_height'])?>"<?php if($scroll!=='pages'): ?> tabindex="0" role="region" aria-label="<?=cms_h($m['title'])?>"<?php endif; ?>>
<?=cms_theme_feature($m,$view,$block,'neighbors')?>
<?php require $part; ?>
<?php if(!empty($m['inline'])&&$m['detail']): $subject=$m['items'][0]+['kind'=>'entry'];require __DIR__.'/common/moderation.php';endif; ?></div>
<?php if(!empty($m['ui_surfaces'])) {require_once dirname(__DIR__).'/common/surfaces.php';base_minimal_object_surfaces($m['ui_surfaces'],'block-'.$block['id']);} ?>
<?=cms_theme_feature($m,$view,$block,'pagination')?>
<?=cms_theme_feature($m,$view,$block,'submission')?>
<?=cms_theme_feature($m,$view,$block,'discussion')?>
</section>
