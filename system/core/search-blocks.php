<?php
require_once __DIR__.'/blocks.php';
require_once dirname(__DIR__).'/public-search.php';
require_once __DIR__.'/search-policy.php';
require_once __DIR__.'/site-section-routes.php';

// The primary placement owns discovery for every block on its structure's page.
// A single indexed join serves listings, including pages with multiple providers.
const CMS_SEARCH_SECTION_JOIN=' LEFT JOIN core_site_sections ss ON ss.page_uid=p.uid LEFT JOIN core_page_blocks primary_block ON primary_block.id=ss.block_id ';
const CMS_SEARCH_SECTION_MODE="CASE WHEN ss.page_uid IS NOT NULL THEN coalesce(json_extract(primary_block.config_json,'$.search_index'),'auto') END AS section_search";
function cms_search_section_allowed(array $row): bool {
    return $row['section_search']===null||cms_function_effective('search_index',$row['section_search'],true);
}

// Page permission and the structure grant are independent. Only fixed SQL
// fragments are produced; actor IDs never become SQL text.
function cms_search_page_access_sql(PDO $db,?int $actor=null): string {
    $access=$actor!==null&&cms_access_allowed($db,$actor,'page.restricted')?'1,2':'1';
    return 'p.access IN ('.$access.') AND '.cms_site_section_visible_sql($actor===null);
}

// Core owns scope, URLs and permission checks; reviewed providers supply
// public records in declared fields, never SQL or arbitrary URLs in JSON.
function cms_search_block_result(array $block,array $item,array $type): array {
    $id=(int)$block['id'];$kind=$item['kind']??null;
    if (!is_string($kind)||!is_string($item['title']??null)) throw new LogicException('Invalid search record.');
    $params=[];
    if (!is_array($item['params']??[])) throw new LogicException('Invalid search selectors.');
    foreach($item['params']??[] as $key=>$value) {
        if (!in_array($key,['pi','ft','bp'],true)||(!is_string($value)&&!is_int($value))) throw new LogicException('Invalid selector.');
        $value=(string)$value;
        if ($key==='pi'?!sps_page_slug_valid($value):!preg_match('/^[1-9]\d*$/D',$value)) throw new LogicException('Invalid selector.');
        $params[$key.'_'.$id]=$value;
    }
    $anchor='block-'.$id;
    if (isset($item['comment'])) {
        if ($block['module_id']!=='@content'||$kind!=='core-comment'||!is_int($item['comment'])||$item['comment']<1||
            !isset($params['pi_'.$id],$params['ft_'.$id])) throw new LogicException('Invalid comment selector.');
        $anchor.='-comment-'.$item['comment'];
    }
    $url=sps_site_page_path($block['slug']).($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');
    $result=['kind'=>$kind,'url'=>cms_local_path($url,cms_content_locale()).'#'.$anchor,'modified'=>(int)($item['modified']??0)];
    foreach($type['fields'] as $field) {
        $value=$item[$field]??'';
        if (!is_string($value)||!preg_match('//u',$value)) throw new LogicException('Invalid search field.');
        $result[$field]=$value;
    }
    return $result+['summary'=>'','text'=>''];
}
function cms_search_block_items(string $kind='all',bool $sitemap=false,array $excluded=[],?callable $fileSink=null,?array $providers=null,?int $actor=null): iterable {
    // Sitemap is a public discovery surface even during a signed-in request.
    if ($sitemap) $actor=null;
    if (!cms_db_exists()) return;
    $db=cms_db();
    $registry=$providers??cms_search_registry($sitemap);
    require_once __DIR__.'/site-section-routes.php';
    $sql="SELECT b.*,p.slug,p.name,p.sitemap,json_extract(primary_block.config_json,'$.module_output') AS section_modules,".CMS_SEARCH_SECTION_MODE." FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid".CMS_SEARCH_SECTION_JOIN."
          WHERE p.published=1 AND p.module='no/module' AND b.enabled=1 AND ".cms_search_page_access_sql($db,$actor)." ORDER BY p.position,b.position,b.id";
    $seen=[];$seenEntries=[];$pageAllowed=[];
    foreach(cms_query($db,$sql,[cms_site_section_host_key()]) as $block) {
        if (!$sitemap&&!cms_search_section_allowed($block)) continue;
        if ($actor!==null) {
            $uid=$block['page_uid'];
            $pageAllowed[$uid]??=cms_content_page_scope_allowed($db,$uid,$actor);
            if (!$pageAllowed[$uid]) continue;
        }
        $module=$block['module_id'];
        if (!str_starts_with($module,'@')&&!cms_module_placement_allowed(json_decode($block['section_modules']??'{}',true,32,JSON_THROW_ON_ERROR),$module)) continue;
        $cap=$registry[$module]??null;
        if (!$cap||!cms_block_available($module)||($sitemap&&(!(int)$block['sitemap']||in_array($block['slug'],$excluded,true)))) continue;
        $types=$sitemap?array_intersect_key($cap['types'],array_flip(cms_tool_capabilities($module)['sitemap']['types']??[])):$cap['types'];
        $files=!$sitemap&&$fileSink!==null&&$cap['files'];
        if (!$types||($kind!=='all'&&!isset($types[$kind])&&!$files)) continue;
        try {
            $provider=cms_block_contract($module);
            if ($module!=='@content') {
                $package=cms_module_package($module);
                if (in_array($package['storage'],['sql','records'],true)&&!cms_module_installed($db,$module)) continue;
            }
            $block['config']=json_decode($block['config_json'],true,32,JSON_THROW_ON_ERROR);
            if (!is_array($block['config'])) throw new RuntimeException('Invalid placement settings.');
            if ($module==='@content'&&($block['config']['view']??'')==='form') continue;
            $scope=$block['scope_key'];
            if (isset($provider['scope'])&&($provider['scope'])($block['config'])!==$scope) throw new RuntimeException('Invalid placement scope.');
            $key=$module."\0".$scope;
            if ($cap['deduplicate']==='scope'&&$scope!==''&&isset($seen[$key])) continue;
            $requested=$module==='@content'&&$sitemap?'core-content':($files?'all':$kind);
            // Only the core content provider understands scoped roles. Other
            // modules retain their declared public-record contract.
            $items=$module==='@content'?($provider['search'])($db,$block,$requested,$actor):($provider['search'])($db,$block,$requested);
            foreach($items as $item) {
                if (!is_array($item)||!is_string($item['kind']??null)) throw new LogicException('Invalid provider record.');
                $type=$types[$item['kind']]??null;
                if (!$type) continue;
                $result=cms_search_block_result($block,$item,$type);
                if (trim($result['title'])==='') continue;
                if ($files&&is_array($item['files']??null)) foreach($item['files'] as $file) $fileSink($file,$result['title']);
                if ($kind==='all'||$kind===$result['kind']) {
                    if ($module==='@content') {
                        $identity=cms_content_id($item['params']['pi']??null).':'.($item['comment']??0);
                        if (isset($seenEntries[$identity])) continue;
                        $seenEntries[$identity]=true;
                    }
                    yield $result;
                }
            }
            if ($cap['deduplicate']==='scope'&&$scope!=='') $seen[$key]=true;
        } catch(Throwable $e) {error_log('CMS: search provider unavailable: '.$module.' '.get_class($e));}
    }
}
