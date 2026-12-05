<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/branding-format.php';
require_once __DIR__.'/media-references.php';
require_once __DIR__.'/content-feeds.php';
require_once __DIR__.'/file-references.php';

function cms_branding_model(PDO $db): array {
    $row=$db->query('SELECT logo_path,icon_path,rss_block_id,json_block_id,revision FROM core_site_branding WHERE singleton=1')->fetch();
    if (!$row) throw new RuntimeException('Site identity unavailable.');
    return $row;
}
// Inspect both images in one snapshot, sharing the descriptor and full
// decoder check when the same image is used twice. Save validates before
// publication; the public view also demands an explicit live reference.
function cms_branding_resolve_many(PDO $db,array $value,bool $public=false): array {
    if (!$db->inTransaction()) throw new LogicException('Branding snapshot required.');
    $site=defined('DR')?DR:dirname(__DIR__,2);
    $out=['logo_path'=>'','icon_path'=>''];$wanted=[];
    foreach(['logo','icon'] as $kind) {
        $key=$kind.'_path';
        try {
            $path=cms_branding_path($value[$key],$kind);
            if ($path!=='') $wanted[$key]=cms_file_url_relative($path,'/files/','media-public');
        } catch(InvalidArgumentException $e) {if (!$public) throw $e;}
    }
    if (!$wanted) return $out;
    if ($public) {
        $rows=[];foreach(sps_media_access_records($site,array_values($wanted),false,$db,true) as $relative=>$access)
            if ($access['record']!==null) $rows[$relative]=$access['record'];
    } else $rows=cms_media_records_by_addresses($db,array_values($wanted));
    $checked=[];
    foreach($wanted as $key=>$relative) {
        try {
            if (!isset($checked[$relative])) {
                $row=$rows[$relative]??null;
                $checked[$relative]=$row!==null?sps_public_media_record_file($db,$site,$relative,$row,cms_file_reference_extensions('image'),true):'';
            }
            if ($checked[$relative]==='') throw new InvalidArgumentException('Select an existing supported image in the site library.');
            $out[$key]=$checked[$relative];
        } catch(InvalidArgumentException|RuntimeException $e) {if (!$public) throw $e;}
    }
    return $out;
}
function cms_branding_save(PDO $db,array $post): void {
    $value=cms_branding_input($post);
    cms_transaction($db,static function(PDO $db) use($value) {
        $images=cms_branding_resolve_many($db,$value);
        $logo=$images['logo_path'];$icon=$images['icon_path'];
        $policy=cms_function_policy($db,true);
        $feeds=cms_content_feed_blocks($db,array_values(array_filter([$value['rss_block_id'],$value['json_block_id']],static fn($id)=>$id!==null)),$policy);
        foreach(['rss','json'] as $format) {
            $id=$value[$format.'_block_id'];
            if ($id===null) continue;
            $feed=$feeds[$id]??null;
            if (!$feed||!in_array($format,$feed['formats'],true))
                throw new DomainException('Select a currently public feed with the required format.');
        }
        if (cms_query($db,'UPDATE core_site_branding SET logo_path=?,icon_path=?,rss_block_id=?,json_block_id=?,revision=revision+1 WHERE singleton=1 AND revision=?',
            [$logo,$icon,$value['rss_block_id'],$value['json_block_id'],$value['revision']])->rowCount()!==1) throw new DomainException('Site identity changed. Reload the form.');
        $refs=[];
        foreach(['logo'=>$logo,'icon'=>$icon] as $field=>$path) if ($path!=='') $refs[$field]=['path'=>$path,'public'=>true];
        cms_media_owner_replace_inside($db,'@branding','catalog','site',$refs);
    });
}
function cms_branding_public(): array {
    $out=['logo_path'=>'','icon_path'=>'','feeds'=>[]];
    try {
        if (!cms_db_exists()) return $out;
        $db=cms_db();
        $read=static function(PDO $db) use($out): array {
            $row=cms_branding_model($db);$policy=cms_function_policy($db,true);$links=[];
            foreach(['rss','json'] as $format) if ($row[$format.'_block_id']!==null) {
                try {
                    $id=(int)$row[$format.'_block_id'];
                    if (!array_key_exists($id,$links)) $links[$id]=cms_content_feed_links($db,$id,cms_content_locale(),$policy);
                    if (isset($links[$id][$format])) $out['feeds'][$format]=$links[$id][$format];
                } catch(Throwable $e) {error_log('CMS: footer feed unavailable');}
            }
            return array_replace($out,cms_branding_resolve_many($db,$row,true));
        };
        $out=$db->inTransaction()?$read($db):cms_transaction($db,$read);
    } catch(Throwable $e) {error_log('CMS: site identity unavailable');}
    return $out;
}

function cms_site_footer_links(array $feeds): array {
    if (!function_exists('sps_module_data')||!is_callable(['Module','enabled'])) return $feeds;
    foreach (['telegram','max'] as $service) {
        try {
            if (!Module::enabled($service)) continue;
            require_once dirname(__DIR__).'/messaging/service.php';
            $settings=sps_storage_json_read(sps_module_data($service).'/settings.dat');
            $url=cms_messaging_public_url($service,$settings['public_url']??'');
            if ($url!=='') $feeds[$service]=$url;
        } catch (Throwable) {error_log('CMS: footer channel unavailable');}
    }
    return $feeds;
}

function cms_branding_feed_options(PDO $db): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_branding_feed_options($db));
    $out=['rss'=>[],'json'=>[]];$policy=cms_function_policy($db,true);
    $ids=array_map('intval',$db->query("SELECT b.id FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        WHERE b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1 ORDER BY p.position,b.position,b.id")->fetchAll(PDO::FETCH_COLUMN));
    foreach(cms_content_feed_blocks($db,$ids,$policy) as $id=>$feed)
        foreach($feed['formats'] as $format)
            $out[$format][$id]='/'.$feed['slug'].' · #'.$id.' '.($feed['config']['title']??'');
    return $out;
}
