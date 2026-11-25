<?php
require_once __DIR__.'/storage/paths.php';
// Shipped JSON defaults and the independently stored JSON override share one module data directory.
function sps_module_settings_fields($id) {
    $counts=['newstape'=>'amt_news','jobs'=>'amt_jobs','scientific'=>'amt_development','events'=>'amt_events'];
    if (isset($counts[$id])) return ['idPage',$counts[$id],'name_rss','description_rss','amt_rss'];
    return match ($id) {
        'mod.sitemap'=>['filtr_page','show_style'],
        'gratitude'=>['name_section','amt_reviews','show_section'],
        'experts'=>['id_page','position_prev','amt_experts'],
        default=>throw new InvalidArgumentException('У модуля нет таких настроек.')
    };
}
function sps_module_value($key,$value) {
    if (!is_string($value)) return null;
    if (str_starts_with($key,'amt_')) {
        if (!ctype_digit($value) || filter_var(ltrim($value,'0') ?: '0',FILTER_VALIDATE_INT)===false) return null;
        return (string)(int)$value;
    }
    if (in_array($key,['id_page','idPage'],true)) return System::validPath($value)?$value:null;
    if ($key==='position_prev') return in_array($value,['2','3','4'],true)?$value:null;
    if (in_array($key,['show_style','show_section'],true)) return in_array($value,['0','1'],true)?$value:null;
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
    $data=array_replace($defaults,sps_storage_json_read($file));
    $out=[];
    foreach ($keys as $key) {
        $v=sps_module_value($key,$data[$key] ?? null);
        $out[$key]=$v ?? (str_starts_with($key,'amt_')?'1':($key==='position_prev'?'3':''));
    }
    return $out;
}
function sps_module_settings_revision(string $id): string {
    return hash('sha256',json_encode(sps_module_settings($id),JSON_THROW_ON_ERROR));
}
function sps_module_settings_save($id,$input,?string $expectedRevision=null) {
    $data=[];
    foreach (sps_module_settings_fields($id) as $key) {
        $value=sps_module_value($key,$input[$key] ?? null);
        if ($value===null) throw new InvalidArgumentException('Проверьте поле «'.$key.'».');
        $data[$key]=$value;
    }
    $file=sps_module_settings_path($id);$dir=dirname($file);
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Каталог настроек недоступен.');
    require_once __DIR__.'/storage-atomic.php';
    $lock=sps_storage_lock($file.'.lock',true);
    try {
        if ($expectedRevision!==null && !hash_equals(sps_module_settings_revision($id),$expectedRevision))
            throw new RuntimeException('Настройки раздела изменились. Откройте форму заново.');
        sps_storage_json_write($file,$data);
    } finally {fclose($lock);}
}
