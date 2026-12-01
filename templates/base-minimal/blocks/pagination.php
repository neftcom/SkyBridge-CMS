<?php $pager=$commentPager??$block['data'];$anchor='#block-'.$block['id'].(isset($commentPager)?'-comments':''); if(($pager['pages']??1)>1): ?>
<nav class="base-pager" aria-label="<?=cms_h(cms_t('pages'))?>">
<?php if($pager['previous']!==null): ?><a href="<?=cms_h($pager['previous'].$anchor)?>">← <?=cms_h(cms_t('previous'))?></a><?php endif; ?>
<?php if(!empty($pager['page_links'])): $last=0; foreach($pager['page_links'] as $n=>$link): ?>
<?php if($last&&$n>$last+1): ?><span aria-hidden="true">…</span><?php endif; $last=$n; ?>
<?php if($n===$pager['number']): ?><strong aria-current="page"><?=$n?></strong><?php else: ?><a href="<?=cms_h($link.$anchor)?>"><?=$n?></a><?php endif; endforeach; else: ?><?=cms_h($pager['number'])?> / <?=cms_h($pager['pages'])?><?php endif; ?>
<?php if($pager['next']!==null): ?><a href="<?=cms_h($pager['next'].$anchor)?>"><?=cms_h(cms_t('next'))?> →</a><?php endif; ?>
</nav><?php endif; ?>
