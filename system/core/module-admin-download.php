<?php
require_once __DIR__.'/module-catalog.php';
function cms_module_admin_download_validate(array $p): void {
    if (($p['admin_download']??null)!==1||($p['admin']??null)!==true||cms_core_package($p['id'])||!in_array('security',$p['uses'],true))
        throw new InvalidArgumentException('Invalid owner download declaration.');
}
function cms_module_admin_download_result($r): array {
    if (!is_array($r)||array_diff(array_keys($r),['filename','content_type','body'])||!is_string($r['filename']??null)||!is_string($r['body']??null)||
        !in_array($r['content_type']??null,['application/json','text/csv'],true)||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,127}\.(?:json|csv)$/D',$r['filename'])||
        !str_ends_with($r['filename'],$r['content_type']==='application/json'?'.json':'.csv')) throw new RuntimeException('Invalid module download.');
    return $r;
}
function cms_module_admin_download(string $id,array $query): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    $db=cms_db();if (!cms_module_owner_session($db)||!Module::enabled($id)) throw new DomainException('Owner download unavailable.');
    require_once dirname(__DIR__).'/storage-atomic.php';
    $guard=sps_storage_lock(sps_data_path('config/module-state.lock'),false,false,true,true);
    if ($guard===null) throw new DomainException('Module state busy.');
    try {
        if (!Module::enabled($id)||!cms_module_owner_session($db)) throw new DomainException('Owner download unavailable.');
        $p=cms_module_package($id);cms_module_admin_download_validate($p);
        $file=cms_package_directory($id).'/download.php';
        if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) throw new RuntimeException('Download provider unavailable.');
        $level=ob_get_level();ob_start();
        try {
            $handler=(static fn(string $file)=>require $file)($file);
            if (!$handler instanceof Closure) throw new RuntimeException('Invalid module download provider.');
            $result=cms_module_admin_download_result($handler($db,$query));
            if (ob_get_level()!==$level+1||ob_get_contents()!=='') throw new RuntimeException('Unexpected download provider output.');
            return $result;
        } finally {while(ob_get_level()>$level) ob_end_clean();}
    } finally {fclose($guard);}
}
