<?php if (!empty($vm['profile_sections'])): ?>
<div class="base-account-sections">
<?php foreach($vm['profile_sections'] as $section): ?>
<section class="base-account-section" aria-label="<?=cms_h($section['title'])?>">
<h2><?=cms_h($section['title'])?></h2>
<?php if ($section['items']): require_once dirname(__DIR__).'/common/surfaces.php';base_minimal_surface_items($section['items']);elseif ($section['id']==='core.projects'): ?><p><?=cms_h(cms_t('project_empty'))?></p><?php endif; ?>
<?php if ($section['id']==='core.projects'): ?><p><a href="<?=cms_h(cms_local_path('/account.php?tab=projects'))?>"><?=cms_h(cms_t('project_manage'))?></a></p><?php endif; ?>
</section>
<?php endforeach; ?>
</div>
<?php endif; ?>
