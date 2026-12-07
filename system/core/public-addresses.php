<?php
require_once __DIR__.'/search-blocks.php';
require_once __DIR__.'/discovery-policy.php';
require_once __DIR__.'/hosts.php';
require_once dirname(__DIR__).'/page-composition.php';
require_once dirname(__DIR__,2).'/system/core/site-editor/article.php';

// Shared public address projection. The kernel owns visibility, canonical
// routes and discovery preferences; optional consumers own XML and views.
function cms_public_address_catalog(): array {
    $out=[];
    foreach(cms_tool_registry('public_addresses') as $id=>$cap)
        foreach($cap['types'] as $kind) $out[]=$id.'|'.$kind;
    sort($out,SORT_STRING);return $out;
}
function cms_public_address_policy_normalize(array $input,array $allowed,bool $strict=true): array {
    if (array_diff(array_keys($input),['tabs','types_off'])) throw new InvalidArgumentException('Unknown public address setting.');
    $tabs=$input['tabs']??true;$types=$input['types_off']??[];
    if (!is_bool($tabs)||!is_array($types)||!array_is_list($types)) throw new InvalidArgumentException('Invalid public address settings.');
    return ['tabs'=>$tabs,'types_off'=>cms_discovery_selectors($types,$allowed,$strict)];
}
function cms_public_address_policy(): array {
    return cms_discovery_policy_read('public_addresses',cms_public_address_catalog());
}
function cms_public_address_revision(array $policy,array $catalog): string {
    return cms_discovery_policy_token('public_addresses',$catalog,$policy);
}
function cms_public_address_registry(array $policy): array {
    $registry=cms_tool_registry('search');
    foreach($registry as $id=>&$cap) {
        $types=cms_tool_capabilities($id)['public_addresses']['types']??[];
        foreach($cap['types'] as $kind=>$type)
            if (!in_array($kind,$types,true)||in_array($id.'|'.$kind,$policy['types_off'],true)) unset($cap['types'][$kind]);
        if (!$cap['types']) unset($registry[$id]);
    }
    unset($cap);return $registry;
}
function cms_public_address_model(): array {
    $policy=cms_public_address_policy();$catalog=cms_public_address_catalog();$rows=[];
    foreach($catalog as $token) {
        [$id,$kind]=explode('|',$token,2);
        $type=cms_tool_capabilities($id)['search']['types'][$kind];
        $rows[]=['token'=>$token,'label'=>cms_tool_label($id,$type['label'],$kind),'module'=>$id,'off'=>in_array($token,$policy['types_off'],true)];
    }
    return ['tabs'=>$policy['tabs'],'rows'=>$rows,'revision'=>cms_public_address_revision($policy,$catalog)];
}
function cms_public_address_save(array $input,$revision): void {
    cms_discovery_policy_save('public_addresses',cms_public_address_catalog(),$input,$revision);
}
function cms_public_address_page_rows(?PDO $db=null,?string $locale=null): iterable {
    $db??=cms_page_db();
    if (!$db) {yield cms_page_seed();return;}
    require_once __DIR__.'/site-section-routes.php';
    yield from cms_query($db,"SELECT p.uid,p.slug,p.name,p.title,p.modified,p.body_json,p.module,cp.entry_id,
        l.title AS translation_title,coalesce(nullif(l.title,''),e.title) AS material_title,e.updated_at AS material_modified
        FROM core_page_document_rows p LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid
        LEFT JOIN core_content_entries e ON e.entry_id=cp.entry_id
        LEFT JOIN core_content_translations l ON l.subject=coalesce(cp.entry_id,p.uid) AND l.locale=?
        WHERE p.access=1 AND p.published=1 AND p.sitemap=1 AND ".cms_site_section_visible_sql(true,$db)." ORDER BY p.position,p.uid",
        [cms_language($locale??cms_content_locale()),cms_site_section_host_key()]);
}
function cms_public_address_rows(): iterable {
    $policy=cms_public_address_policy();$origin=cms_current_origin();$seen=[];
    foreach(cms_public_address_page_rows() as $page) {
        if ($page['module']!=='no/module'&&!Module::isIntegrationPage($page['module'])) continue;
        $path=sps_site_page_path($page['slug']);$url=$origin.cms_local_path($path);
        if (!empty($page['entry_id'])) {
            if (cms_site_section_host_key()!=='') continue; // typed canonical URLs belong to the primary origin
            if ($page['material_title']!==null&&!isset($seen[$url])) {
                $seen[$url]=true;
                yield ['url'=>$url,'title'=>$page['material_title'],'modified'=>max((int)$page['material_modified'],(int)$page['modified']),'child'=>false];
            }
            continue;
        }
        $title=sps_search_plain($page['title']?:$page['name']);
        $tabs=$page['module']==='no/module'?cms_page_authored_tabs(sps_article_decode($page['body_json'])):[];
        if (!$tabs&&$page['module']==='no/module'&&($page['translation_title']??null)!==null)
            $title=$page['translation_title'];
        if (!isset($seen[$url])) {
            $seen[$url]=true;
            yield ['url'=>$url,'title'=>$title,'modified'=>(int)$page['modified'],'child'=>false];
        }
        if ($policy['tabs']) foreach(array_slice($tabs,1) as $tab) {
            $url=$origin.cms_local_path($path.'?tab='.rawurlencode($tab['id']));
            if (isset($seen[$url])) continue;$seen[$url]=true;
            yield ['url'=>$url,'title'=>$tab['title'].' · '.$title,'modified'=>(int)$page['modified'],'child'=>true];
        }
    }
    foreach(cms_search_block_items('all',true,[],null,cms_public_address_registry($policy)) as $item) {
        $url=$origin.explode('#',$item['url'],2)[0];
        if (isset($seen[$url])) continue;$seen[$url]=true;
        yield ['url'=>$url,'title'=>$item['title'],'modified'=>$item['modified'],'child'=>true];
    }
}
