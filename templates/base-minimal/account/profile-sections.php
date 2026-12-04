<?php if (!empty($vm['profile_sections'])): ?>
<div class="base-account-sections">
<?php foreach($vm['profile_sections'] as $section): ?>
<section class="base-account-section" aria-label="<?=cms_h($section['title'])?>">
<h2><?=cms_h($section['title'])?></h2>
<?php if ($section['items']): ?><dl class="base-account-facts">
<?php foreach($section['items'] as $item): ?>
<dt><?php if ($item['href']!==''): ?><a href="<?=cms_h($item['href'])?>" rel="noreferrer"><?=cms_h($item['label'])?></a><?php else: ?><?=cms_h($item['label'])?><?php endif; ?></dt>
<dd><?=cms_h($item['value'])?></dd>
<?php endforeach; ?>
</dl><?php elseif ($section['id']==='core.projects'): ?><p><?=cms_h(cms_t('project_empty'))?></p><?php endif; ?>
<?php if ($section['id']==='core.projects'): ?><p><a href="<?=cms_h(cms_local_path('/account.php?tab=projects'))?>"><?=cms_h(cms_t('project_manage'))?></a></p><?php endif; ?>
</section>
<?php endforeach; ?>
</div>
<?php endif; ?>
