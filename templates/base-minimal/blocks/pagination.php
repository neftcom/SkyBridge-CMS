<?php $pager=$commentPager??$block['data']??$search;
$anchor=isset($block['id'])?'#block-'.$block['id'].(isset($commentPager)?'-comments':''):'';
$numbered=($block['pagination_variant']??null)!=='compact'&&!empty($pager['page_links']); if(($pager['pages']??1)>1): ?>
<nav class="base-pager" aria-label="<?=cms_h(cms_t('pages'))?>">
<?php if($pager['previous']!==null): ?><a href="<?=cms_h($pager['previous'].$anchor)?>">← <?=cms_h(cms_t('previous'))?></a><?php endif; ?>
<?php if($numbered): $last=0; foreach($pager['page_links'] as $n=>$link): ?>
<?php if($last&&$n>$last+1): ?><span aria-hidden="true">…</span><?php endif; $last=$n; ?>
<?php if($n===$pager['number']): ?><strong aria-current="page"><?=$n?></strong><?php else: ?><a href="<?=cms_h($link.$anchor)?>"><?=$n?></a><?php endif; endforeach; else: ?><span aria-current="page"><?=cms_h($pager['number'])?> / <?=cms_h($pager['pages'])?></span><?php endif; ?>
<?php if($pager['next']!==null): ?><a href="<?=cms_h($pager['next'].$anchor)?>"><?=cms_h(cms_t('next'))?> →</a><?php endif; ?>
</nav><?php endif; ?>
