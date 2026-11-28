<?php
require_once __DIR__.'/storage/paths.php';
// Shipped JSON defaults and the independently stored JSON override share one module data directory.
function sps_module_extra_defaults(string $id): array {
    return match($id) {
        'mod.sitemap'=>array_fill_keys(['map_tabs','map_news','map_jobs','map_scientific','map_events','map_topics','map_experts','map_expert_docs'],'1'),
        'gratitude'=>['review_home_order'=>'random','review_archive_order'=>'catalog'],
        'experts'=>['people_order'=>'catalog','people_bio'=>'1'],
        'documents'=>['doc_company_order'=>'catalog','doc_company_description'=>'collapsed',
            'doc_council_order'=>'catalog','doc_council_description'=>'collapsed',
            'doc_laboratory_order'=>'catalog','doc_laboratory_description'=>'collapsed',
            'doc_expertise_order'=>'catalog','doc_expertise_description'=>'collapsed'],
        default=>[]
    };
}
function sps_module_settings_fields($id) {
    $counts=['newstape'=>'amt_news','jobs'=>'amt_jobs','scientific'=>'amt_development','events'=>'amt_events'];
    if (isset($counts[$id])) return ['idPage',$counts[$id],'name_rss','description_rss','amt_rss'];
    $base=match ($id) {
        'mod.sitemap'=>['filtr_page','show_style'],
        'gratitude'=>['name_section','amt_reviews','show_section'],
        'experts'=>['id_page','position_prev','amt_experts'],
        'documents'=>[],
        default=>throw new InvalidArgumentException('У модуля нет таких настроек.')
    };
    return array_merge($base,array_keys(sps_module_extra_defaults($id)));
}
function sps_module_value($key,$value) {
    if (!is_string($value)) return null;
    if (str_starts_with($key,'amt_')) {
        if (!ctype_digit($value) || filter_var(ltrim($value,'0') ?: '0',FILTER_VALIDATE_INT)===false) return null;
        return (string)(int)$value;
    }
    if (in_array($key,['id_page','idPage'],true)) return System::validPath($value)?$value:null;
    if ($key==='position_prev') return in_array($value,['2','3','4'],true)?$value:null;
    if ($key==='review_home_order') return in_array($value,['random','reverse','catalog'],true)?$value:null;
    if (in_array($key,['review_archive_order','people_order'],true) || preg_match('/^doc_(?:company|council|laboratory|expertise)_order$/D',$key))
        return in_array($value,['catalog','reverse','title'],true)?$value:null;
    if (preg_match('/^doc_(?:company|council|laboratory|expertise)_description$/D',$key))
        return in_array($value,['collapsed','expanded','title'],true)?$value:null;
    if (str_starts_with($key,'map_') || in_array($key,['show_style','show_section','people_bio'],true)) return in_array($value,['0','1'],true)?$value:null;
    if ($key==='filtr_page') return implode(',',array_filter(array_map('trim',explode(',',$value)),[System::class,'validPath']));
    return htmlspecialchars(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function sps_module_settings_path($id) {
    $dir=sps_module_data($id);
    $file=$dir.'/config.json';
    if (realpath(dirname($dir))!==dirname($dir) || is_link($dir) || (file_exists($dir) && !is_dir($dir)) || is_link($file))
        throw new RuntimeException('Недоступно хранилище настроек.');
    return $file;
}
function sps_module_settings($id) {
    $keys=sps_module_settings_fields($id);$file=sps_module_settings_path($id);
    $defaults=sps_storage_json_read(sps_module_data($id).'/defaults.json');
    $extra=sps_module_extra_defaults($id);
    $data=array_replace($extra,$defaults,sps_storage_json_read($file));
    $out=[];
    foreach ($keys as $key) {
        $v=sps_module_value($key,$data[$key] ?? null);
        $out[$key]=$v ?? ($extra[$key] ?? (str_starts_with($key,'amt_')?'1':($key==='position_prev'?'3':'')));
    }
    return $out;
}
function sps_module_settings_revision(string $id): string {
    return hash('sha256',json_encode(sps_module_settings($id),JSON_THROW_ON_ERROR));
}
function sps_module_settings_save($id,$input,?string $expectedRevision=null) {
    if (!is_array($input)) throw new InvalidArgumentException('Некорректные настройки.');
    $file=sps_module_settings_path($id);$dir=dirname($file);
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Каталог настроек недоступен.');
    require_once __DIR__.'/storage-atomic.php';
    $lock=sps_storage_lock($file.'.lock',true);
    try {
        if ($expectedRevision!==null && !hash_equals(sps_module_settings_revision($id),$expectedRevision))
            throw new RuntimeException('Настройки раздела изменились. Откройте форму заново.');
        $data=[];$current=sps_module_settings($id);$extra=sps_module_extra_defaults($id);
        foreach (sps_module_settings_fields($id) as $key) {
            $value=sps_module_value($key,array_key_exists($key,$input)?$input[$key]:(isset($extra[$key])?$current[$key]:null));
            if ($value===null) throw new InvalidArgumentException('Проверьте поле «'.$key.'».');
            $data[$key]=$value;
        }
        sps_storage_json_write($file,$data);
    } finally {fclose($lock);}
}

// Display ordering never changes the editorial index or publication visibility.
function sps_module_display_rows(array $rows,string $order,?callable $title=null): array {
    if ($order==='reverse') return array_reverse($rows,true);
    if ($order!=='title') return $rows;
    $title ??= static fn($row)=>html_entity_decode(strip_tags((string)($row[1] ?? '')),ENT_QUOTES|ENT_HTML5,'UTF-8');
    uasort($rows,static function($a,$b) use($title) {
        $x=$title($a);$y=$title($b);
        if (function_exists('mb_strtolower')) {$x=mb_strtolower($x,'UTF-8');$y=mb_strtolower($y,'UTF-8');}
        return strnatcasecmp($x,$y);
    });
    return $rows;
}
