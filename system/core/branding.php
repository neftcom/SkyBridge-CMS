<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/branding-format.php';
require_once __DIR__.'/media-references.php';
require_once __DIR__.'/content-feeds.php';
require_once dirname(__DIR__).'/public-media.php';

function cms_branding_model(PDO $db): array {
    $row=$db->query('SELECT logo_path,icon_path,rss_block_id,json_block_id,revision FROM core_site_branding WHERE singleton=1')->fetch();
    if (!$row) throw new RuntimeException('Site identity unavailable.');
    return $row;
}
function cms_branding_resolve(string $path,string $kind): string {
    if ($path==='') return '';
    $path=cms_branding_path($path,$kind);
    $relative=rawurldecode(substr($path,7));
    $file=sps_data_path('media/'.$relative);
    $ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));
    if (!is_file($file)||realpath($file)!==$file||!sps_media_type_matches($ext,$file)||!@getimagesize($file))
        throw new InvalidArgumentException('Select an existing supported image in the site library.');
    return $path;
}
function cms_branding_save(PDO $db,array $post): void {
    $value=cms_branding_input($post);
    $logo=cms_branding_resolve($value['logo_path'],'logo');
    $icon=cms_branding_resolve($value['icon_path'],'icon');
    cms_transaction($db,static function(PDO $db) use($value,$logo,$icon) {
        foreach(['rss','json'] as $format) {
            $id=$value[$format.'_block_id'];
            if ($id===null) continue;
            $feed=cms_content_feed_block($db,$id);
            if (!$feed||!in_array($format,cms_content_feed_formats($feed['config']),true))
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
        $db=cms_db();$row=cms_branding_model($db);
        foreach(['rss','json'] as $format) if ($row[$format.'_block_id']!==null) {
            try {
                $links=cms_content_feed_links($db,(int)$row[$format.'_block_id'],cms_content_locale());
                if (isset($links[$format])) $out['feeds'][$format]=$links[$format];
            } catch(Throwable $e) {error_log('CMS: footer feed unavailable');}
        }
        foreach(['logo','icon'] as $kind) {
            $key=$kind.'_path';
            try {$out[$key]=cms_branding_resolve($row[$key],$kind);}
            catch(InvalidArgumentException|RuntimeException $e) {}
        }
    } catch(Throwable $e) {error_log('CMS: site identity unavailable');}
    return $out;
}

function cms_site_footer_links(array $feeds): array {
    if (!function_exists('sps_module_data')||!is_callable(['Module','enabled'])) return $feeds;
    foreach (['telegram','max'] as $service) {
        try {
            if (!Module::enabled($service)) continue;
            require_once dirname(__DIR__,2).'/modules/contact-inbox/public.php';
            $settings=sps_storage_json_read(sps_module_data($service).'/settings.dat');
            $url=sps_contact_public_url($service,$settings['public_url']??'');
            if ($url!=='') $feeds[$service]=$url;
        } catch (Throwable) {error_log('CMS: footer channel unavailable');}
    }
    return $feeds;
}

function cms_branding_feed_options(PDO $db): array {
    $out=['rss'=>[],'json'=>[]];
    foreach($db->query("SELECT b.id,p.slug FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        WHERE b.module_id='@content' AND b.enabled=1 AND p.access=1 AND p.published=1 ORDER BY p.position,b.position,b.id") as $row) {
        $id=(int)$row['id'];$feed=cms_content_feed_block($db,$id);
        if (!$feed) continue;
        foreach(cms_content_feed_formats($feed['config']) as $format)
            $out[$format][$id]='/'.$row['slug'].' · #'.$id.' '.($feed['config']['title']??'');
    }
    return $out;
}
