<?php
require_once __DIR__.'/search-blocks.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/sitemap-format.php';
require_once dirname(__DIR__).'/page-composition.php';
require_once dirname(__DIR__,2).'/system/core/site-editor/article.php';

// The sitemap is a core service. The HTML block is an optional consumer.
// Search exclusions must not affect XML discovery; each tool has its policy.
function cms_sitemap_catalog(): array {
    $out=[];
    foreach(cms_tool_registry('sitemap') as $id=>$cap)
        foreach($cap['types'] as $kind) $out[]=$id.'|'.$kind;
    sort($out,SORT_STRING);return $out;
}
function cms_sitemap_policy_normalize(array $input,array $allowed,bool $strict=true): array {
    if (array_diff(array_keys($input),['tabs','types_off'])) throw new InvalidArgumentException('Unknown sitemap setting.');
    $tabs=$input['tabs']??true;$types=$input['types_off']??[];
    if (!is_bool($tabs)||!is_array($types)||!array_is_list($types)) throw new InvalidArgumentException('Invalid sitemap settings.');
    $out=[];
    foreach($types as $v) {
        if (!is_string($v)) throw new InvalidArgumentException('Invalid sitemap type.');
        if (!in_array($v,$allowed,true)) {
            if ($strict) throw new InvalidArgumentException('Unknown sitemap provider.');
            continue;
        }
        $out[$v]=true;
    }
    $types=array_keys($out);sort($types,SORT_STRING);
    return ['tabs'=>$tabs,'types_off'=>$types];
}
function cms_sitemap_policy(): array {
    return cms_sitemap_policy_normalize(sps_storage_json_read(sps_data_path('config/sitemap.json'),[]),cms_sitemap_catalog(),false);
}
function cms_sitemap_revision(array $policy,array $catalog): string {
    return hash('sha256',json_encode([$policy,$catalog],JSON_THROW_ON_ERROR));
}
function cms_sitemap_registry(array $policy): array {
    $registry=cms_tool_registry('search');
    foreach($registry as $id=>&$cap) {
        $types=cms_tool_capabilities($id)['sitemap']['types']??[];
        foreach($cap['types'] as $kind=>$type)
            if (!in_array($kind,$types,true)||in_array($id.'|'.$kind,$policy['types_off'],true)) unset($cap['types'][$kind]);
        if (!$cap['types']) unset($registry[$id]);
    }
    unset($cap);return $registry;
}
function cms_sitemap_model(): array {
    $policy=cms_sitemap_policy();$catalog=cms_sitemap_catalog();$rows=[];
    foreach($catalog as $token) {
        [$id,$kind]=explode('|',$token,2);
        $type=cms_tool_capabilities($id)['search']['types'][$kind];
        $rows[]=['token'=>$token,'label'=>cms_tool_label($id,$type['label'],$kind),'module'=>$id,'off'=>in_array($token,$policy['types_off'],true)];
    }
    return ['tabs'=>$policy['tabs'],'rows'=>$rows,'revision'=>cms_sitemap_revision($policy,$catalog)];
}
function cms_sitemap_save(array $input,$revision): void {
    $catalog=cms_sitemap_catalog();$next=cms_sitemap_policy_normalize($input,$catalog);
    $path=sps_data_path('config/sitemap.json');$lock=sps_storage_lock($path.'.lock',true);
    try {
        if (!is_string($revision)||!hash_equals(cms_sitemap_revision(cms_sitemap_policy(),$catalog),$revision))
            throw new DomainException('Sitemap settings changed.');
        sps_storage_json_write($path,$next);
    } finally {fclose($lock);}
}
function cms_sitemap_page_rows(): iterable {
    $db=cms_page_db();
    if (!$db) {yield cms_page_seed();return;}
    require_once __DIR__.'/site-section-routes.php';
    yield from cms_query($db,"SELECT p.uid,p.slug,p.name,p.title,p.modified,p.body_json,p.module,cp.entry_id FROM core_pages p LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid
        WHERE p.access=1 AND p.published=1 AND p.sitemap=1 AND ".cms_site_section_visible_sql()." ORDER BY p.position,p.uid",[cms_site_section_host_key()]);
}
function sps_sitemap_rows(): iterable {
    $policy=cms_sitemap_policy();$origin=cms_current_origin();$seen=[];
    foreach(cms_sitemap_page_rows() as $page) {
        if ($page['module']!=='no/module'&&!Module::isIntegrationPage($page['module'])) continue;
        $path=sps_site_page_path($page['slug']);$url=$origin.cms_local_path($path);
        if (!empty($page['entry_id'])) {
            if (cms_site_section_host_key()!=='') continue; // typed canonical URLs belong to the primary origin
            require_once __DIR__.'/content-pages.php';
            $entry=cms_content_page_entry(cms_db(),$page['uid'],cms_content_locale());
            if ($entry&&!isset($seen[$url])) {
                $seen[$url]=true;
                yield ['url'=>$url,'title'=>$entry['title'],'modified'=>max((int)$entry['updated_at'],(int)$page['modified']),'child'=>false];
            }
            continue;
        }
        $title=sps_search_plain($page['title']?:$page['name']);
        $tabs=$page['module']==='no/module'?cms_page_authored_tabs(sps_article_decode($page['body_json'])):[];
        if (!$tabs&&$page['module']==='no/module'&&($translation=cms_translation($page['uid'],cms_content_locale()))!==null)
            $title=$translation['title'];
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
    foreach(cms_search_block_items('all',true,[],null,cms_sitemap_registry($policy)) as $item) {
        $url=$origin.explode('#',$item['url'],2)[0];
        if (isset($seen[$url])) continue;$seen[$url]=true;
        yield ['url'=>$url,'title'=>$item['title'],'modified'=>$item['modified'],'child'=>true];
    }
}
function sps_sitemap_xml(): string {
    return cms_sitemap_render(sps_sitemap_rows(),cms_current_origin().cms_local_path('/sitemap.xml'))??throw new LogicException('Sitemap unavailable.');
}
function cms_sitemap_serve(array $query): void {
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    header('Cache-Control: no-cache');header('Content-Type: application/xml; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    if (!in_array($method,['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);return;}
    $part=null;
    if (array_key_exists('part',$query)) {
        $part=filter_var($query['part'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($part===false) {http_response_code(400);return;}
    }
    try {
        $xml=cms_sitemap_render(sps_sitemap_rows(),cms_current_origin().cms_local_path('/sitemap.xml'),$part);
        if ($xml===null) {http_response_code(404);return;}
        if ($method==='GET') echo $xml;
    } catch(Throwable $e) {http_response_code(503);header('Cache-Control: no-store');error_log('CMS: sitemap unavailable');}
}
function cms_sitemap_page(int $number,int $size): array {
    $count=0;$items=[];$last=[];
    foreach(sps_sitemap_rows() as $row) {
        $group=intdiv($count,$size)+1;
        if ($count%$size===0) $last=[];
        ++$count;$last[]=$row;
        if ($group===$number) $items[]=$row;
    }
    $pages=max(1,(int)ceil($count/$size));
    if ($number>$pages) {$number=$pages;$items=$last;}
    return ['items'=>$items,'number'=>$number,'pages'=>$pages];
}
