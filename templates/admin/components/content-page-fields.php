<?php require_once dirname(__DIR__,2).'/base-minimal/components/field-control.php';$pg=$c['page'];$pageFlag=['type'=>'boolean','empty'=>false,'options'=>['0'=>$tr('no'),'1'=>$tr('yes')]]; ?>
<details <?=$pg['enabled']?'open':''?>><summary><?=$h($tr('content_page_address'))?></summary>
<div class="core-grid">
<input type="hidden" name="page[revision]" value="<?=$h($pg['revision'])?>">
<?php if($pg['revision']): ?><input type="hidden" name="page[enabled]" value="1"><?php else: ?>
<label><?=$h($tr('content_page'))?><?=cms_field_control('page[enabled]',$pageFlag,$pg['enabled']?'1':'0')?></label>
<?php endif; ?>
<label><?=$h($tr('site_builder_slug'))?><input name="page[slug]" value="<?=$h($pg['slug'])?>" placeholder="my-page" pattern="[a-z0-9]+([._-][a-z0-9]+)*"></label>
<label><?=$h($tr('content_view'))?><?=cms_field_control('page[presentation]',['type'=>'select','empty'=>false,'options'=>['standard'=>$tr('content_page_standard'),'card'=>$tr('content_page_card')]],$pg['presentation'])?></label>
<label><?=$h($tr('access'))?><?=cms_field_control('page[access]',['type'=>'select','empty'=>false,'options'=>[1=>$tr('content_page_access_1'),2=>$tr('content_page_access_2'),0=>$tr('content_page_access_0')]],(string)(int)$pg['access'])?></label>
<?php foreach(['published'=>'content_page_visible','sitemap'=>'public_addresses','menu'=>'navigation'] as $pageOption=>$label): ?><label><?=$h($tr($label))?><?=cms_field_control('page['.$pageOption.']',$pageFlag,$pg[$pageOption]?'1':'0')?></label><?php endforeach; ?>
</div>
<?php if($pg['revision']): ?><p><a target="_blank" rel="noopener" href="<?=$h(sps_site_page_path($pg['slug']))?>">/<?=$h($pg['slug'])?></a></p><?php endif; ?>
</details>
