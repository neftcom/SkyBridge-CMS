<?php
require_once __DIR__.'/search-blocks.php';
require_once __DIR__.'/query-page.php';
require_once dirname(__DIR__).'/storage/pdf-search.php';
require_once dirname(__DIR__).'/storage/media-access.php';
require_once dirname(__DIR__,2).'/system/core/site-editor/article.php';
require_once dirname(__DIR__).'/page-composition.php';

function sps_search_add_document(array &$docs,$reference,string $title='',string $description='',bool $explicit=false): void {
    if (!is_string($reference) || $reference==='') return;
    $relative=sps_media_ref_path($reference);
    if ($relative==='') return;
    try {
        if (!$explicit && strtolower(pathinfo($relative,PATHINFO_EXTENSION))!=='pdf') return;
        if (cms_media_record_id_from_address($relative)===null) return;
        $url=cms_media_url($relative);
    } catch(Throwable $error) {return;}
    if (isset($docs[$relative]) && (!$explicit || !empty($docs[$relative]['explicit']))) return;
    // Do not query or open the file during candidate collection. Resolve
    // existence, display name, current version and ACL once per distinct ID.
    $docs[$relative]=['kind'=>'document','url'=>$url,'title'=>$title,
        'summary'=>$description,'text'=>'','explicit'=>$explicit,'relative'=>$relative];
}
function sps_search_html_documents(array &$docs,string $html,string $title): void {
    foreach (sps_media_html_paths($html) as $relative) {
        if (strtolower(pathinfo($relative,PATHINFO_EXTENSION))!=='pdf') continue;
        $url=cms_media_url($relative);
        sps_search_add_document($docs,$url,'',$title);
    }
}

// The only actor that can unlock a document is the verified host-bound
// browser account in the same snapshot used for media delivery.
function cms_search_document_items(string $site,array $docs,?int $actor=null): iterable {
    if (!$docs) return;
    $access=cms_media_snapshot($site,static function(PDO $db) use($site,$docs,$actor): array {
        $authenticated=$actor!==null&&cms_account_session_actor($db)===$actor;
        return sps_media_access_records($site,array_keys($docs),$authenticated,$db);
    })??[];
    foreach($docs as $relative=>$doc) {
        $row=$access[$relative]['record']??null;
        if ($row===null) continue;
        if ($doc['title']==='') $doc['title']=$row['name'];
        // Use the descriptor of the AUTHORIZED version. Do not query the
        // latest version again after ACL evaluation, or materialize bytes.
        $doc['text']='';
        try {
            $source=sps_derived_cache_descriptor($row,$relative,'pdf');
            if ($source!==null) $doc['text']=sps_pdf_search_cached_text($site,$source)??'';
        } catch(Throwable $e) {error_log('CMS: PDF derivative unavailable');}
        $doc['pdf_text']=$doc['text']!=='';
        yield $doc;
    }
}
function cms_search_page_rows(?int $actor=null,?string $locale=null,?PDO $db=null): iterable {
    $db??=cms_page_db();
    if (!$db) {yield cms_page_seed();return;}
    require_once __DIR__.'/site-section-routes.php';
    $columns=$locale===null?'':',l.locale AS search_locale,l.title AS search_title,l.summary AS search_description,l.body AS search_body';
    $join=$locale===null?'':' LEFT JOIN core_content_translations l ON l.subject=p.uid AND l.locale=?';
    $args=$locale===null?[]:[cms_language($locale)];
    [$scope,$scopeArgs]=$actor===null?['1=1',[]]:cms_content_page_scope_predicate('p',$actor,$db);
    $sql="SELECT p.uid,p.slug,p.name,p.title,p.description,p.modified,p.body_json,cp.entry_id,".cms_search_section_mode_sql($db).$columns." FROM core_page_document_rows p LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid".CMS_SEARCH_SECTION_JOIN.$join."
        WHERE p.published=1 AND p.module='no/module' AND ".cms_search_page_access_sql($db,$actor)." AND ($scope) ORDER BY p.position,p.uid";
    $policy=cms_function_policy($db,$db->inTransaction());
    foreach(cms_query($db,$sql,[...$args,cms_site_section_host_key(),...$scopeArgs]) as $page) {
        if (!cms_search_section_allowed($page,$policy)) continue;
        yield $page;
    }
}
function cms_search_page_items(bool $documents,array &$docs,?int $actor=null): iterable {
    require_once __DIR__.'/content-pages.php';
    require_once __DIR__.'/content-media.php';
    $locale=cms_content_locale();
    foreach(cms_content_read_batches(cms_search_page_rows($actor,$locale)) as $batch) {
        $typed=array_column(array_filter($batch,static fn($p)=>!empty($p['entry_id'])),'uid');
        $entries=$values=$media=[];
        if ($typed) {
            $db=cms_db();$entries=cms_content_page_entries_many($db,$typed,$locale,$actor);
            $values=cms_content_values_many($db,array_values($entries),true,true,$locale);
            if ($documents) $media=cms_content_media_values_many($db,array_values($entries),true,$locale);
        }
        foreach($batch as $page) {
            $id=$page['slug'];
            if (!empty($page['entry_id'])) {
                $entry=$entries[$page['uid']]??null;
                if (!$entry) continue;
                $type=$entry['type_key'];$key=$entry['entry_id'];$text=sps_search_plain($entry['body']);
                foreach($values[$type][$key]??[] as $value) $text.="\n".$value['title'].': '.$value['value'];
                if ($documents) {
                    sps_search_html_documents($docs,$entry['body'],$entry['title']);
                    foreach(cms_content_media_field_refs($media[$type][$key]??[]) as $ref)
                        if ($ref['kind']==='file') sps_search_add_document($docs,$ref['path'],$ref['label'],$entry['title'],true);
                }
                yield ['kind'=>'page','url'=>cms_content_location_href(['slug'=>$id,'block'=>null],$key,$locale),'title'=>$entry['title'],
                    'summary'=>$entry['summary'],'text'=>$text,'modified'=>max((int)$entry['updated_at'],(int)$page['modified'])];
                continue;
            }
            $record=sps_article_decode($page['body_json']);
            $tabs=cms_page_authored_tabs($record);
            $url=sps_site_page_path($id);$title=sps_search_plain($page['title']?:$page['name']);
            $translated=!$tabs&&isset($page['search_locale']);
            $common=['kind'=>'page','modified'=>(int)$page['modified']];
            if ($translated) {
                yield $common+['url'=>cms_local_path($url),'title'=>$page['search_title'],'summary'=>$page['search_description'],'text'=>$page['search_body']];
                continue;
            }
            if (!$tabs) $tabs=[['id'=>'','title'=>'','html'=>sps_article_html($record)]];
            foreach($tabs as $i=>$tab) {
                $href=cms_local_path($url.($i?'?tab='.rawurlencode($tab['id']):''));
                $name=$title.($tab['title']!==''?' · '.$tab['title']:'');
                $html=$tab['html'];
                if ($documents) sps_search_html_documents($docs,$html,$name);
                yield $common+['url'=>$href,'title'=>$name,'summary'=>sps_search_plain($page['description']),'text'=>sps_search_plain($html)];
            }
        }
    }
}
// Public callers (bots, integrations) must not inherit the request cookie.
function sps_search_public_items(string $kind='all'): iterable {
    yield from cms_search_items($kind);
}
function cms_search_items(string $kind='all',?int $actor=null): iterable {
    if (!isset(sps_search_kinds()[$kind])) throw new InvalidArgumentException('Unknown search type.');
    $documents=in_array($kind,['all','document'],true);$docs=[];
    if (in_array($kind,['all','page','document'],true)) foreach(cms_search_page_items($documents,$docs,$actor) as $page)
        if ($kind!=='document') yield $page;
    $sink=$documents?static function($file,string $title) use (&$docs): void {
        if (!is_array($file)||!is_string($file['url']??null)) return;
        $label=$file['label']??'';
        sps_search_add_document($docs,$file['url'],is_string($label)?$label:'',$title,true);
    }:null;
    yield from cms_search_block_items($kind,false,[],$sink,null,$actor);
    yield from cms_search_document_items(DR,$docs,$actor);
}
// Query and pagination are shared by HTML, modules and the public API. The
// actor is passed by a verified server controller, never by request data.
function cms_search_query_input(array $query,?array $labels=null): array {
    $q=$query['q']??'';$kind=$query['kind']??'all';$mode=$query['match']??'all';$sort=$query['sort']??'relevance';$size=$query['size']??'12';
    $terms=sps_search_terms($q);$labels??=sps_search_kinds();
    if (!is_string($kind)||!isset($labels[$kind])) throw new InvalidArgumentException('Invalid search type.');
    $number=filter_var($query['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($number===false) throw new InvalidArgumentException('Invalid result page.');
    if (!is_string($mode)||!isset(sps_search_match_modes()[$mode])||!is_string($sort)||!isset(sps_search_sort_modes()[$sort])||
        (!is_string($size)&&!is_int($size))||filter_var($size,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) throw new InvalidArgumentException('Invalid search options.');
    return ['q'=>$q,'kind'=>$kind,'match'=>$mode,'sort'=>$sort,'size'=>(int)$size,'p'=>$number,'terms'=>$terms,'labels'=>$labels];
}
function cms_search_query(array $input,?int $actor=null): array {
    return cms_search_queries([$input],$actor)[0];
}
function cms_search_queries(array $inputs,?int $actor=null): array {
    if (!array_is_list($inputs)) throw new InvalidArgumentException('Invalid search plan.');
    $labels=sps_search_kinds();$requests=[];$queries=[];
    foreach($inputs as $input) {
        if (!is_array($input)) throw new InvalidArgumentException('Invalid search input.');
        $request=cms_search_query_input($input,$labels);$requests[]=$request;
        ['q'=>$q,'kind'=>$kind,'match'=>$mode,'sort'=>$sort,'terms'=>$terms]=$request;
        $phrase=cms_search_word_spacing(sps_search_fold($q));
        $queries[]=compact('terms','kind','mode','sort','phrase')+['p'=>$request['p'],'size'=>$request['size']];
    }
    $ranked=sps_search_pages_many(static fn(string $kind): iterable=>cms_search_items($kind,$actor),$queries,$labels);
    $out=[];
    foreach($requests as $i=>$request) $out[]=$request+$ranked[$i];
    return $out;
}
// The HTML controller adds presentation details, never a separate query engine.
function cms_search_view(array $query): array {
    $q=$query['q']??'';$kind=$query['kind']??'all';$number=1;$items=[];$terms=[];$error='';$total=0;$pages=1;
    $mode=$query['match']??'all';$sort=$query['sort']??'relevance';$size=$query['size']??'12';
    $matches=sps_search_match_modes();$sorts=sps_search_sort_modes();$sizes=[12,24,48,96];
    $labels=['all'=>cms_t('j0452')];
    try {
        if ((!is_string($size)&&!is_int($size))||!in_array((string)$size,array_map('strval',$sizes),true)) throw new InvalidArgumentException('Invalid search page size.');
        require_once __DIR__.'/api.php';
        $input=array_intersect_key($query,array_flip(['q','kind','match','sort','size','p']));
        $input['q']=$q;$input['size']=(int)$size;
        if (array_key_exists('p',$input)) {
            $page=filter_var($input['p'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($page===false) throw new InvalidArgumentException('Invalid result page.');
            $input['p']=$page;
        }
        $context=cms_db_exists()?CmsCoreApiContext::session(cms_db()):CmsCoreApiContext::anonymous();
        $result=cms_core_api_call('search.query',$input,$context);
        ['labels'=>$labels,'terms'=>$terms,'total'=>$total,'pages'=>$pages,'number'=>$number,'items'=>$items]=$result;
    } catch(InvalidArgumentException $e) {http_response_code(400);$error=cms_t('j0363');$number=1;try {$labels=sps_search_kinds();} catch(Throwable $ignored) {}}
    catch(Throwable $e) {http_response_code(503);$error=cms_t('j0397');$number=1;error_log('CMS: search unavailable');}
    $q=is_string($q)&&strlen($q)<=480?$q:'';$kind=is_string($kind)&&isset($labels[$kind])?$kind:'all';
    $mode=is_string($mode)&&isset($matches[$mode])?$mode:'all';$sort=is_string($sort)&&isset($sorts[$sort])?$sort:'relevance';
    $size=(is_int($size)||is_string($size))&&in_array((string)$size,array_map('strval',$sizes),true)?(int)$size:12;
    $pager=static fn($p)=>cms_local_path('/search?'.http_build_query(['q'=>$q,'kind'=>$kind,'match'=>$mode,'sort'=>$sort,'size'=>$size,'p'=>$p],'','&',PHP_QUERY_RFC3986));
    return ['q'=>$q,'kind'=>$kind,'match'=>$mode,'sort'=>$sort,'size'=>$size,'sizes'=>$sizes,'matches'=>array_map('cms_t',$matches),'sorts'=>array_map('cms_t',$sorts),'labels'=>$labels,'terms'=>$terms,'error'=>$error,'total'=>$total,
        'items'=>$items,'number'=>$number,'pages'=>$pages,
        'previous'=>$number>1?$pager($number-1):null,'next'=>$number<$pages?$pager($number+1):null,
        'language'=>cms_content_locale()];
}
