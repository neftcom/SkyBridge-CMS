<?php if(!empty($capabilityModel)||!empty($def['uses'])): ?>
<h2><?=cms_h(cms_t('j0374'))?></h2>
<?php if(!empty($def['uses'])): ?><p><?=cms_h(implode(', ',$def['uses']))?></p><?php endif; ?>
<?php if(isset($capabilityModel['search'])): $searchCapability=$capabilityModel['search']; ?>
<h3><?=cms_h(cms_t('j0379'))?></h3>
<p><?=cms_h(cms_t('j0376'))?>: <?=cms_h(cms_t('scope_'.$searchCapability['deduplicate']))?></p>
<dl><?php foreach($searchCapability['types'] as $kind=>$type): ?>
<dt><?=cms_h(cms_mt($id,$type['label'],$kind))?> <code><?=cms_h($kind)?></code></dt>
<dd><?=cms_h(cms_t('j0375'))?>: <?=cms_h(implode(', ',$type['fields']))?></dd>
<?php endforeach; ?></dl>
<?php endif; ?>
<?php if(isset($capabilityModel['catalogs'])): ?><p><?=cms_h(cms_t('j0311'))?>: <code>API <?=cms_h((string)$capabilityModel['catalogs']['api'])?></code></p><?php endif; ?>
<?php if(isset($capabilityModel['media'])): ?><p><?=cms_h(cms_t('j0405'))?>: <code><?=cms_h($capabilityModel['media']['source'])?></code></p><?php endif; ?>
<?php if(isset($capabilityModel['sitemap'])): ?><p><?=cms_h(cms_t('j0334'))?>: <?=cms_h(implode(', ',$capabilityModel['sitemap']['types']))?></p><?php endif; ?>
<?php endif; ?>
