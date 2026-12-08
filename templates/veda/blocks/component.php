<?php $component=$m['component'];$icons=['none'=>'','arrow'=>'→','download'=>'↓','external'=>'↗','file'=>'▤','info'=>'ℹ']; ?>
<section class="cms-block<?=($block['display_variant']??null)==='compact'?' cms-density-compact':''?>" id="block-<?=cms_h($block['id'])?>">
<?php if($m['title']!==''): ?><h2><?=cms_h($m['title'])?></h2><?php endif; ?>
<div class="cms-component cms-component-<?=cms_h($component['direction'])?> cms-component-align-<?=cms_h($component['align'])?> cms-component-gap-<?=cms_h($component['gap'])?>">
<?php $open=0;foreach($component['nodes'] as $node):
    $depth=$node['depth']??0;
    while($open>$depth) {echo '</div>';--$open;}
    if ($node['role']==='group') { ?>
<div class="cms-component cms-component-group cms-component-<?=cms_h($node['direction'])?> cms-component-align-<?=cms_h($node['align'])?> cms-component-gap-<?=cms_h($node['gap'])?>">
<?php ++$open;continue;} ?>
<?php if($node['role']==='button'): ?>
<a class="cms-component-button cms-component-variant-<?=cms_h($node['variant'])?> cms-component-size-<?=cms_h($node['size'])?>"<?php if($node['color']!==''): ?> style="--component-color:<?=cms_h($node['color'])?>;--component-contrast:<?=cms_h($node['contrast'])?>"<?php endif; ?> href="<?=cms_h($node['href'])?>"<?php if($node['action']==='download'): ?> download<?php elseif($node['action']==='new_tab'): ?> target="_blank" rel="noopener noreferrer"<?php endif; ?>><?php if($node['icon']!=='none'): ?><span aria-hidden="true"><?=cms_h($icons[$node['icon']])?></span> <?php endif; ?><?=cms_h($node['text'])?></a>
<?php elseif($node['role']==='image'): ?><img class="cms-component-picture cms-component-size-<?=cms_h($node['size'])?>" src="<?=cms_h($node['href'])?>" alt="<?=cms_h($node['label'])?>" loading="lazy" decoding="async">
<?php elseif($node['role']==='heading'): ?><h3><?=cms_h($node['text'])?></h3>
<?php elseif($node['role']==='rich'): ?><div class="base-prose"><?=$node['text']?></div>
<?php else: ?><p class="cms-preserve"><?=cms_h($node['boolean']?cms_t($node['text']==='1'?'yes':'no'):$node['text'])?></p><?php endif; ?>
<?php endforeach;while($open>0) {echo '</div>';--$open;} ?>
</div></section>
