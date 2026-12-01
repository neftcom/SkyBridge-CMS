<?php
require_once __DIR__.'/core/locale.php';
// Pure view policy: no paths are opened or changed here.
function sps_media_view_types(?string $locale=null): array {
    return ['all'=>cms_t('all',$locale),'images'=>cms_mt('file_manager','images','',$locale),'documents'=>cms_t('ctype_documents',$locale),'archives'=>cms_mt('file_manager','archives','',$locale),'audio-video'=>cms_mt('file_manager','av','',$locale),'other'=>cms_mt('file_manager','other_files','',$locale),'folders'=>cms_mt('file_manager','folders_only','',$locale)];
}
function sps_media_view_orders(?string $locale=null): array {
    return ['name'=>cms_mt('file_manager','sort_name','',$locale),'name-desc'=>cms_mt('file_manager','sort_name_desc','',$locale),'size'=>cms_mt('file_manager','sort_size','',$locale),'size-desc'=>cms_mt('file_manager','sort_size_desc','',$locale),'modified'=>cms_mt('file_manager','sort_oldest','',$locale),'modified-desc'=>cms_mt('file_manager','sort_newest','',$locale),'extension'=>cms_mt('file_manager','sort_ext','',$locale)];
}
function sps_media_view_options(array $query): array {
    $type=$query['type'] ?? 'all';$order=$query['order'] ?? 'name';$extension=$query['ext'] ?? '';
    if (!is_string($type) || !isset(sps_media_view_types('ru')[$type])) $type='all';
    if (!is_string($order) || !isset(sps_media_view_orders('ru')[$order])) $order='name';
    if (!is_string($extension) || !preg_match('/^[a-zA-Z0-9]{0,32}$/D',$extension)) $extension='';
    $size=filter_var($query['size'] ?? 8,FILTER_VALIDATE_INT);
    if (!in_array($size,[8,12,25,50,100,200],true)) $size=8;
    return ['type'=>$type,'order'=>$order,'ext'=>strtolower($extension),'size'=>$size];
}
function sps_media_view_category(array $row): string {
    if ($row['directory']) return 'folders';
    $ext=strtolower(pathinfo($row['name'],PATHINFO_EXTENSION));
    if (in_array($ext,['jpg','jpeg','jfif','png','gif','webp','avif','svg','ico','bmp','tif','tiff','heic','heif','jxl','apng'],true)) return 'images';
    if (in_array($ext,['pdf','txt','md','csv','rtf','doc','docx','xls','xlsx','ppt','pptx','odt','ods','odp','epub','djvu'],true)) return 'documents';
    if (in_array($ext,['zip','7z','rar','tar','gz','bz2','xz','zst','tgz'],true)) return 'archives';
    if (in_array($ext,['mp3','wav','ogg','m4a','aac','flac','mp4','webm','mov','avi','mkv','mpeg'],true)) return 'audio-video';
    return 'other';
}
function sps_media_view_apply(array $items,array $options): array {
    $items=array_values(array_filter($items,static function($row) use($options) {
        if ($row['directory']) return true; // folders remain navigable under every filter
        if ($options['type']!=='all' && sps_media_view_category($row)!==$options['type']) return false;
        return $options['ext']==='' || strtolower(pathinfo($row['name'],PATHINFO_EXTENSION))===$options['ext'];
    }));
    $order=$options['order'];
    usort($items,static function($a,$b) use($order) {
        $dirs=$b['directory']<=>$a['directory'];if ($dirs) return $dirs;
        $name=strnatcasecmp($a['name'],$b['name']) ?: strcmp($a['name'],$b['name']);
        if ($order==='name-desc') return -$name;
        $cmp=match($order) {
            'size'=>$a['size']<=>$b['size'],'size-desc'=>$b['size']<=>$a['size'],
            'modified'=>$a['modified']<=>$b['modified'],'modified-desc'=>$b['modified']<=>$a['modified'],
            'extension'=>strcasecmp(pathinfo($a['name'],PATHINFO_EXTENSION),pathinfo($b['name'],PATHINFO_EXTENSION)),
            default=>0
        };
        return $cmp ?: $name;
    });
    return $items;
}
function sps_media_view_summary(array $items): array {
    $out=['files'=>0,'folders'=>0,'bytes'=>0,'extensions'=>[]];
    foreach ($items as $row) {
        if ($row['directory']) {++$out['folders'];continue;}
        ++$out['files'];$out['bytes']+=$row['size'];
        $ext=strtolower(pathinfo($row['name'],PATHINFO_EXTENSION));
        if (preg_match('/^[a-z0-9]{1,32}$/D',$ext)) $out['extensions'][$ext]=($out['extensions'][$ext] ?? 0)+1;
    }
    ksort($out['extensions'],SORT_NATURAL);
    return $out;
}

// Reconstruct only allowed view parameters after a row operation, never a URL.
function sps_media_view_return(array $post): array {
    $view=[];foreach(['q','page','size','type','order','ext'] as $key) if(is_string($post['return_'.$key]??null))$view[$key]=$post['return_'.$key];
    $q=$view['q']??'';if(!preg_match('//u',$q))$q='';
    return ['q'=>$q,'page'=>filter_var($view['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1]+sps_media_view_options($view);
}
