<?php
// Theme-owned presentation of the common typed UI model. No database reads,
// arbitrary renderer names, raw HTML, inline events or executable actions.
function base_minimal_surface_label(array $item): void {
    if ($item['href']!==''): ?><a href="<?=cms_h($item['href'])?>" rel="noreferrer"><?=cms_h($item['label'])?></a><?php
    else: echo cms_h($item['label']);
    endif;
}
function base_minimal_surface_items(array $items): void {
    if (!$items) return;
    ?><dl class="cms-surface-facts"><?php foreach($items as $item): ?>
<dt><?php base_minimal_surface_label($item); ?></dt>
<?php if($item['value']!==''): ?><dd><?=cms_h($item['value'])?></dd><?php else: ?><dd class="base-sr-only"></dd><?php endif; ?>
<?php endforeach; ?></dl><?php
}
function base_minimal_surface_groups(array $sections): void {
    foreach($sections as $section) {
        if (!$section['items']) continue;
        ?><section class="cms-surface-section" aria-label="<?=cms_h($section['title'])?>"><h2><?=cms_h($section['title'])?></h2>
<?php base_minimal_surface_items($section['items']); ?></section><?php
    }
}
function base_minimal_surface_layout_start(array $shell): void {
    $left=$shell['sidebar-left']??[];$right=$shell['sidebar-right']??[];
    if (!$left&&!$right) return;
    ?><div class="base-frame base-surface-layout<?=$left?' has-left':''?><?=$right?' has-right':''?>">
<?php if($left): ?><details class="base-surface-side base-surface-left veda-site-sidebar" open><summary><?=cms_h(cms_tt('veda','menu'))?></summary><?php base_minimal_surface_groups($left); ?></details><?php endif;
}
function base_minimal_surface_layout_end(array $shell): void {
    $left=$shell['sidebar-left']??[];$right=$shell['sidebar-right']??[];
    if (!$left&&!$right) return;
    if($right): ?><aside class="base-surface-side base-surface-right" aria-label="<?=cms_h(cms_t('ui_zone_sidebar_right'))?>"><?php base_minimal_surface_groups($right); ?></aside><?php endif;
    ?></div><?php
}
function base_minimal_object_surfaces(array $zones,string $instance): void {
    $actions=$zones['actions']??[];$tabs=$zones['tabs']??[];
    if ($actions): ?><div class="cms-surface-actions" aria-label="<?=cms_h(cms_t('ui_zone_actions'))?>">
<?php foreach($actions as $section): ?><section aria-label="<?=cms_h($section['title'])?>"><h3><?=cms_h($section['title'])?></h3><?php base_minimal_surface_items($section['items']); ?></section><?php endforeach; ?>
</div><?php endif;
    if (!$tabs) return;
    // IDs are deterministic inside the current object, not request slugs.
    // Without JS every panel remains visible; the enhancer enables tabs.
    $id=static fn(array $s): string=>'ui-panel-'.substr(hash('sha256',$instance."\0".$s['id']),0,32);
    ?><div class="cms-surface-tabs" data-cms-surface-tabs>
<div class="sps-tabs cms-surface-tablist" role="tablist" aria-label="<?=cms_h(cms_t('ui_zone_tabs'))?>" hidden>
<?php foreach($tabs as $section): $panel=$id($section); ?><button type="button" role="tab" id="<?=$panel?>-tab" aria-controls="<?=$panel?>" aria-selected="false" tabindex="-1"><?=cms_h($section['title'])?></button><?php endforeach; ?>
</div>
<?php foreach($tabs as $section): $panel=$id($section); ?><section id="<?=$panel?>" class="cms-surface-panel" data-cms-surface-panel aria-label="<?=cms_h($section['title'])?>"><h3><?=cms_h($section['title'])?></h3><?php base_minimal_surface_items($section['items']); ?></section><?php endforeach; ?>
</div><?php
}
