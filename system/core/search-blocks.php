<?php
require_once __DIR__.'/blocks.php';
require_once dirname(__DIR__).'/public-search.php';
require_once __DIR__.'/search-policy.php';
require_once __DIR__.'/site-section-routes.php';

// The primary placement owns discovery for every block on its structure's page.
// A single indexed join serves listings, including pages with multiple providers.
const CMS_SEARCH_SECTION_JOIN=' LEFT JOIN core_site_sections ss ON ss.page_uid=p.uid LEFT JOIN core_page_blocks primary_block ON primary_block.id=ss.block_id ';
function cms_search_section_mode_sql(?PDO $db=null): string {
    $mode=cms_database_json_text_sql($db,'primary_block.config_json','search_index',true);
    return "CASE WHEN ss.page_uid IS NOT NULL THEN coalesce($mode,'auto') END AS section_search";
}
function cms_search_section_allowed(array $row,?array $policy=null): bool {
    return $row['section_search']===null||cms_function_effective('search_index',$row['section_search'],true,$policy);
}

// Page permission and the structure grant are independent. Only fixed SQL
// fragments are produced; actor IDs never become SQL text.
function cms_search_page_access_sql(PDO $db,?int $actor=null): string {
    $access=$actor!==null&&cms_access_allowed($db,$actor,'page.restricted')?'1,2':'1';
    return 'p.access IN ('.$access.') AND '.cms_site_section_visible_sql($actor===null,$db);
}

// Core owns scope, URLs and permission checks; reviewed providers supply
// public records in declared fields, never SQL or arbitrary URLs in JSON.
function cms_search_block_result(array $block,array $item,array $type): array {
    $id=(int)$block['id'];$kind=$item['kind']??null;
    if (!is_string($kind)||!is_string($item['title']??null)) throw new LogicException('Invalid search record.');
    $params=[];
    $itemParams=$item['params']??[];
    if (!is_array($itemParams)) throw new LogicException('Invalid search selectors.');
    $custom=$type['selectors']??null;
    $keys=$custom??['pi','ft','bp'];
    if($custom!==null&&(array_diff($custom,array_keys($itemParams))||array_diff(array_keys($itemParams),$custom)))
        throw new LogicException('Incomplete resource identity.');
    // Use the declaration order, not provider insertion order, for stable URLs.
    $values=$custom===null?$itemParams:array_replace(array_fill_keys($custom,null),$itemParams);
    foreach($values as $key=>$value) {
        if (!in_array($key,$keys,true)||(!is_string($value)&&!is_int($value))) throw new LogicException('Invalid selector.');
        $value=(string)$value;
        if ($key==='pi'?!sps_page_slug_valid($value):!preg_match('/^[1-9]\d*$/D',$value)) throw new LogicException('Invalid selector.');
        if(($custom!==null||$key!=='pi')&&filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)
            throw new LogicException('Resource identity overflow.');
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
    return $result+cms_search_record_projection($item,$type,$block['name']);
}
function cms_search_record_projection(array $item,array $type,string $pageLabel): array {
    $out=[];
    foreach($type['fields'] as $field) {
        $value=$item[$field]??'';
        if (!is_string($value)||!preg_match('//u',$value)) throw new LogicException('Invalid search field.');
        $out[$field]=$value;
    }
    // Search needs a readable label even when the module's own title is off.
    // The already accessible page label is safe; never substitute a hidden
    // module value or use it to rank a result.
    return $out+['title'=>sps_search_plain($pageLabel),'summary'=>'','text'=>''];
}
// Shared records may have different effective search projections on different
// structures. Deduplicate identical projections without discarding a later
// placement that permits additional fields or attachments.
function cms_search_scope_key(string $module,string $scope,array $types,bool $publicAddresses): string {
    $key=$module."\0".$scope;
    if (!$publicAddresses&&$module!=='@content') {
        $projection=[];
        foreach($types as $kind=>$type) $projection[$kind]=[$type['fields'],$type['files']];
        $key.="\0".hash('sha256',json_encode($projection,JSON_THROW_ON_ERROR));
    }
    return $key;
}
function cms_search_block_items(string $kind='all',bool $publicAddresses=false,array $excluded=[],?callable $fileSink=null,?array $providers=null,?int $actor=null): iterable {
    // Public addresses are a discovery surface even during a signed-in request.
    if ($publicAddresses) $actor=null;
    if (!cms_db_exists()) return;
    $db=cms_db();
    $registry=$providers??cms_search_registry($publicAddresses);
    $policy=cms_function_policy($db,$db->inTransaction());
    require_once __DIR__.'/site-section-routes.php';
    [$scope,$scopeArgs]=$actor===null?['1=1',[]]:cms_content_page_scope_predicate('p',$actor,$db);
    // Anonymous public discovery must also honor the live placement ACL.
    $placementGate=$publicAddresses?' AND '.cms_placement_access_read_predicate('b.id')[0]:'';
    // module_output is a JSON object, not a scalar text value. Read the
    // same configuration through the common policy parser; no extra query.
    $sql="SELECT b.*,p.slug,p.name,p.sitemap,ss.page_uid AS section_uid,primary_block.config_json AS section_config,".cms_search_section_mode_sql($db)." FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid".CMS_SEARCH_SECTION_JOIN."
          WHERE p.published=1 AND p.module='no/module' AND b.enabled=1 AND ".cms_search_page_access_sql($db,$actor)." AND ($scope)$placementGate ORDER BY p.position,b.position,b.id";
    $seen=[];$seenEntries=[];$seenResources=[];
    foreach(cms_query($db,$sql,[cms_site_section_host_key(),...$scopeArgs]) as $block) {
        if (!$publicAddresses&&!cms_search_section_allowed($block,$policy)) continue;
        $module=$block['module_id'];$cap=$registry[$module]??null;
        if (!$cap||($publicAddresses&&(!(int)$block['sitemap']||in_array($block['slug'],$excluded,true)))) continue;
        try {
            if ($module!=='@content'&&!cms_presentation_provider_ready($module)) continue;
            $modes=$block['section_uid']===null?[]:cms_section_output_modes_from_config($block['section_config']);
            $types=$publicAddresses?array_intersect_key($cap['types'],array_flip(cms_tool_capabilities($module)['public_addresses']['types']??[])):$cap['types'];
            $types=cms_search_project_types($module,$types,!$publicAddresses&&$fileSink!==null&&$cap['files'],$modes,$policy);
            $files=(bool)array_filter(array_column($types,'files'));
            if (!$types||($kind!=='all'&&!isset($types[$kind])&&!$files)) continue;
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
            $key=cms_search_scope_key($module,$scope,$types,$publicAddresses);
            if ($cap['deduplicate']==='scope'&&$scope!==''&&isset($seen[$key])) continue;
            $requested=$module==='@content'&&$publicAddresses?'core-content':($files?'all':$kind);
            // Only the core content provider understands scoped roles. Other
            // modules retain their declared public-record contract.
            $items=$module==='@content'?($provider['search'])($db,$block,$requested,$actor,$files):($provider['search'])($db,$block,$requested);
            foreach($items as $item) {
                if (!is_array($item)||!is_string($item['kind']??null)) throw new LogicException('Invalid provider record.');
                $type=$types[$item['kind']]??null;
                if (!$type) continue;
                $result=cms_search_block_result($block,$item,$type);
                if (trim($result['title'])==='') continue;
                if ($type['files']&&is_array($item['files']??null)) foreach($item['files'] as $file) $fileSink($file,$result['title']);
                if ($kind==='all'||$kind===$result['kind']) {
                    if ($module==='@content') {
                        $identity=cms_content_id($item['params']['pi']??null).':'.($item['comment']??0);
                        if (isset($seenEntries[$identity])) continue;
                        $seenEntries[$identity]=true;
                    }
                    if($publicAddresses&&isset($type['selectors'])) {
                        $identity=serialize([$module,$item['kind'],array_map(static fn($key)=>(string)$item['params'][$key],$type['selectors'])]);
                        if(isset($seenResources[$identity])) continue;
                        $seenResources[$identity]=true;
                    }
                    yield $result;
                }
            }
            if ($cap['deduplicate']==='scope'&&$scope!=='') $seen[$key]=true;
        } catch(Throwable $e) {
            error_log('CMS: search provider unavailable: '.$module.' '.get_class($e));
            // An incomplete catalogue must not be interpreted by IndexNow
            // as evidence that previously public resources were deleted.
            if($publicAddresses) throw new RuntimeException('Public address projection unavailable.',0,$e);
        }
    }
}


// Identify detail requests from the deployed declarations, not from arbitrary
// query prefixes. Private/search/pagination state is never a resource identity.
function cms_discovery_requested_resources(array $query): array {
    $keys=[];$out=[];
    foreach(cms_tool_registry('public_addresses') as $id=>$cap)
        foreach(cms_tool_capabilities($id)['search']['types']??[] as $type)
            foreach($type['selectors']??[] as $key) $keys[$key]=true;
    foreach($query as $key=>$value) if(is_string($key)&&preg_match('/^([a-z][a-z0-9]{1,15})_([1-9][0-9]*)$/D',$key,$m)&&isset($keys[$m[1]]))
        $out[$m[2]][$m[1]]=$value;
    return $out;
}
// Called by the page model in its existing snapshot; the module supplies
// only its resolved public identity. URL construction and ACL stay in core.
function cms_discovery_page_identity(PDO $db,array $block,array $provider,array $model,object $page,array $modes,array $requested): ?array {
    if(!$db->inTransaction()||!isset($provider['public_identity'])||!$requested) return null;
    $module=$block['module_id'];$caps=cms_tool_capabilities($module);
    $item=($provider['public_identity'])($model);
    if(!is_array($item)||!in_array($item['kind']??null,$caps['public_addresses']['types']??[],true)) return null;
    $type=$caps['search']['types'][$item['kind']]??null;
    if(!$type||!isset($type['selectors'])||array_diff_key($requested,$item['params']??[])||array_diff_key($item['params']??[],$requested)) return null;
    foreach($item['params'] as $key=>$value)
        if((!is_string($requested[$key])&&!is_int($requested[$key]))||(string)$requested[$key]!== (string)$value) return null;
    $types=cms_search_project_types($module,[$item['kind']=>$type],false,$modes,cms_function_policy($db,true));
    if(!isset($types[$item['kind']])||!cms_content_page_scope_allowed($db,$page->uid)) return null;
    [$acl,$args]=cms_placement_access_read_predicate('b.id');
    if(cms_query($db,'SELECT 1 FROM core_page_blocks b WHERE b.id=? AND b.page_uid=? AND b.enabled=1 AND '.$acl,[(int)$block['id'],$page->uid,...$args])->fetchColumn()===false)
        return null;
    return cms_search_block_result($block+['slug'=>$page->id,'name'=>$page->name],$item,$types[$item['kind']]);
}
