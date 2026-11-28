<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/core/catalogs.php';
require_once dirname(__DIR__).'/site-editor/article.php';
require_once dirname(__DIR__,2).'/system/competencies.php';
require_once dirname(__DIR__,2).'/system/editor-revision.php';
require_once dirname(__DIR__,2).'/system/public-search.php';
require_once dirname(__DIR__,2).'/system/page-routes.php';
require_once dirname(__DIR__,2).'/system/site-origin.php';
require_once dirname(__DIR__,2).'/system/site-templates.php';
// Read the same page IDs and lists as the public templates. The origin is deployment configuration.
function sps_origin() {
    // The neutral template never falls back to the original company domain.
    $url=$GLOBALS['cms_host']['origin'] ?? sps_site_origin_from_server();
    if (!preg_match('~^https?://[a-z0-9.-]+(?::[0-9]+)?$~iD', $url)) throw new RuntimeException('SPS_SITE_URL');
    return $url;
}
function cms_primary_record_origin(): string {
    return sps_site_origin_from_server();
}
function sps_text($html) {
    return trim(html_entity_decode(strip_tags((string)$html), ENT_QUOTES|ENT_HTML5, 'UTF-8'));
}
function sps_xml($value) {
    return htmlspecialchars((string)$value, ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE|ENT_DISALLOWED, 'UTF-8');
}
function sps_site_page_available($page): bool {
    return $page?->show==='1' && ($page->module==='no/module' || Module::isIntegrationPage($page->module));
}
function sps_sections() {
    global $Config;
    $sections=[];
    $routes=sps_page_route_list();
    foreach ($routes as $id) {
        $page=Page::find($id,$Config,$routes);
        if (sps_site_page_available($page)) $sections[$id]=$page;
    }
    return $sections;
}
function sps_feed_modules() {
    return ['news'=>'newstape', 'jobs'=>'jobs', 'scientific'=>'scientific', 'events'=>'events'];
}
// Public block instances provide the canonical placement for feeds and
// search. Their host page is a universal page; module is a temporary view
// context for existing record readers, never a stored page assignment.
function sps_material_placement_pages(string $module,?string $preferred=null,?string $scope=null): array {
    global $Config;
    if (!Module::enabled($module)||!cms_db_exists()) return [];
    $db=cms_db();
    if (!cms_catalog_supported($module)) return [];
    $ready=cms_catalog_ready($db,$module);
    $join=$ready?' JOIN '.cms_catalog_prefix($module).'catalogs c ON c.scope_key=b.scope_key AND c.public=1':'';
    $sql="SELECT p.slug,b.id,b.scope_key FROM core_pages p JOIN core_page_blocks b ON b.page_uid=p.uid".$join
        ." WHERE p.access=1 AND p.published=1 AND p.module='no/module' AND b.enabled=1 AND b.module_id=? AND json_extract(b.config_json,'$.catalog')=b.scope_key";
    $args=[$module];
    if (!$ready) $sql.=" AND b.scope_key='catalog'";
    if ($scope!==null) {$sql.=' AND b.scope_key=?';$args[]=cms_catalog_scope($scope);}
    $sql.=' ORDER BY CASE WHEN p.slug=? THEN 0 ELSE 1 END,p.position,b.position,b.id';$args[]=$preferred??'';
    $out=[];
    foreach(cms_query($db,$sql,$args) as $row) {
        $p=Page::find($row['slug'],$Config);
        if (!$p||$p->show!=='1') continue;
        $p->module=$module;$p->publicationBlock=(int)$row['id'];$p->publicationScope=$row['scope_key'];$out[]=$p;
    }
    return $out;
}
function sps_feed_section($module,$cfg=null) {
    if (!in_array($module,sps_feed_modules(),true)||!Module::enabled($module)) return null;
    $cfg??=sps_module_feed_config($module);
    $placements=sps_material_placement_pages($module,$cfg['page']??null);
    if ($placements) return $placements[0];
    return null;
}
function sps_module_feed_config($module) {
    if (!in_array($module,sps_feed_modules(),true)) throw new InvalidArgumentException('module');
    extract(sps_module_settings($module));
    return ['page'=>$idPage, 'title'=>sps_text($name_rss), 'description'=>sps_text($description_rss), 'limit'=>max(0,(int)$amt_rss)];
}
// Reuse the editorial index contract; no persistent cache or new storage.
function sps_site_rows($module): array {
    $path=sps_data_path('modules/'.$module.'/list.dat');
    return sps_content_index_fields($path,$module==='events',true);
}
// A consumer that needs both metadata and rows passes the same checked list.
// Event fields travel with the internal record so cards and sorting do not
// reopen the same configuration. No new fields are emitted in RSS/JSON.
function sps_records($page, $withBody=false, $latest=null, ?array $rows=null) {
    $module=$page->module;
    $queries=['newstape'=>'id-news','jobs'=>'id-jobs','scientific'=>'id-scientific'];
    if (!isset($queries[$module]) && !in_array($module,['experts','events'],true)) return;
    if ($latest!==null && $latest<=0) return;
    $dir=sps_module_data($module);
    if (cms_catalog_supported($module)) {
        if (!isset($page->publicationScope,$page->publicationBlock)||!cms_db_exists()) return;
        $db=cms_db();
        if (!cms_catalog_ready($db,$module)) return;
        $scope=cms_catalog_scope($page->publicationScope);
        if ($rows===null) $rows=cms_catalog_public_rows($db,$module,$scope);
        elseif (count($rows)===1) {
            $only=reset($rows);if (!is_array($only)||!is_string($only[0]??null)||!cms_catalog_record_public($db,$module,$scope,$only[0])) return;
        } else $rows=array_intersect_key($rows,cms_catalog_public_ids($db,$module,$scope));
    } else $rows ??= sps_site_rows($module);
    if ($latest !== null) $rows=array_reverse($rows,true);
    $count=0;$base='/'.rawurlencode($page->id);$collection=sps_site_page_path($page->id);$origin=sps_origin();
    foreach ($rows as $f) {
        $id=$f[0];
        if (!System::validPath($id)||!sps_content_row_public($module,$f)) continue;
        if ($latest!==null && $count>=$latest) break;
        $event=null;
        $path=isset($page->publicationBlock)?$collection.'?pi_'.$page->publicationBlock.'='.rawurlencode($id):(isset($queries[$module])?$collection.'?'.$queries[$module].'='.rawurlencode($id):$base.'/'.rawurlencode($id));
        $title=$f[1] ?? ''; $image=''; $date=0; $body=''; $type=''; $size=0;
        if ($module==='events') {
            if (!cms_record_is_file($dir.'/cfg_'.$id.'.dat') || is_link($dir.'/cfg_'.$id.'.dat') || !cms_record_is_file($dir.'/content_'.$id.'.dat')) continue;
            $event=sps_event_fields($dir.'/cfg_'.$id.'.dat');
            $title=$event['name_event'] ?? ''; $date=strtotime(($event['data_for_rss'] ?? '').' '.($event['time_for_rss'] ?? '')) ?: 0;
            $modified=(int)($event['last_edit_date'] ?? 0);
            $file=$dir.'/content_'.$id.'.dat'; $image=$event['link_img'] ?? '';
            $type=$event['imagetype'] ?? ''; $size=(int)($event['length'] ?? 0);
        } elseif ($module==='experts') {
            $modified=(int)($f[4] ?? 0); $file=$dir.'/prev-'.$id.'.dat';
        } else {
            $offset=['newstape'=>7,'jobs'=>4,'scientific'=>6][$module];
            $date=strtotime(($f[$offset] ?? '').' '.($f[$offset+1] ?? '')) ?: 0;
            $modified=(int)($f[$offset+2] ?? 0);
            $image=$f[$module==='jobs'?3:5] ?? '';
            $size=(int)($f[$offset+3] ?? 0); $type=$f[$offset+4] ?? '';
            $file=$dir.'/txt-'.$id.'.dat';
        }
        if (!cms_record_is_file($file) || is_link($file) || ($module==='experts' && (!cms_record_is_file($dir.'/cfg-'.$id.'.dat') || is_link($dir.'/cfg-'.$id.'.dat')))) continue;
        $summary='';
        if ($withBody) {
            if (isset($queries[$module])) {
                $article=sps_article_read($file);
                $view=sps_article_public_view($article,null,false);
                $body=sps_search_plain($view['html']);$summary=$view['summary'];
            } else $body=sps_search_plain(sps_competence_public_html(cms_record_contents($file)));
        }
        $url=$origin.cms_local_path($path,cms_content_locale());
        $guid=isset($page->publicationBlock)?'urn:cms:'.hash('sha256',cms_primary_record_origin()."\0".$module."\0".$id):(isset($queries[$module])?$origin.$base.'?id='.rawurlencode($id):$url);
        $record=['id'=>$id,'url'=>$url,'guid'=>$guid,'title'=>sps_text($title),'text'=>$body,'summary'=>$summary,
            'date'=>$date,'modified'=>$modified];
        if ($event!==null) $record['event']=$event;
        if (str_starts_with($image,'/files/') && $size>0 && str_starts_with($type,'image/')) {
            $record['attachment']=['url'=>$origin.str_replace(' ','%20',$image),'mime_type'=>$type,'size_in_bytes'=>$size];
        }
        ++$count;
        yield $record;
    }
}
// Strict event calendar date, distinct from the RSS publication date.
function sps_pub_event_date(array $record,DateTimeZone $zone): ?DateTimeImmutable {
    $raw=trim($record['event']['data_event'] ?? '');
    $date=DateTimeImmutable::createFromFormat('!d.m.Y',$raw,$zone);
    return $date && $date->format('d.m.Y')===$raw?$date:null;
}
require_once dirname(__DIR__).'/events/record.php';
require_once __DIR__.'/output-settings.php';
require_once __DIR__.'/feeds.php';
require_once dirname(__DIR__,2).'/system/core/sitemap.php';
