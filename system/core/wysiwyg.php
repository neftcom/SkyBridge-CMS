<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/locale.php';

// Only local, reviewed distributions. A web form cannot install executable
// JavaScript or choose an arbitrary URL. The native editor is never disabled.
function cms_wysiwyg_catalog(): array {
    return ['jodit'=>['name'=>'Jodit','major'=>4],'suneditor'=>['name'=>'SunEditor','major'=>3]];
}
function cms_wysiwyg_assets(string $id,?string $root=null): array {
    $spec=cms_wysiwyg_catalog()[$id]??throw new InvalidArgumentException('Unknown editor.');
    $dir=($root??dirname(__DIR__,2)).'/templates/admin/assets/wysiwyg/vendor/'.$id;
    $result=$spec+['id'=>$id,'ready'=>false,'directory'=>'templates/admin/assets/wysiwyg/vendor/'.$id,'version'=>''];
    if (!is_dir($dir)||realpath($dir)!==$dir) return $result;
    $manifest=$dir.'/package.json';
    if (!is_file($manifest)||realpath($manifest)!==$manifest||filesize($manifest)>16384) return $result;
    try {
        $m=json_decode(file_get_contents($manifest),true,8,JSON_THROW_ON_ERROR);
        if (!is_array($m)||($m['id']??null)!==$id||($m['license']??null)!=='MIT'||
            !is_string($m['version']??null)||!preg_match('/^'.$spec['major'].'\.\d+\.\d+$/D',$m['version'])) return $result;
        foreach(['editor.js','editor.css','LICENSE.txt'] as $file) {
            $path=$dir.'/'.$file;$hash=$m['sha256'][$file]??null;
            if (!is_file($path)||realpath($path)!==$path||!is_readable($path)||!is_string($hash)||
                !preg_match('/^[a-f0-9]{64}$/D',$hash)||!hash_equals($hash,hash_file('sha256',$path))) return $result;
        }
        $result['ready']=true;$result['version']=$m['version'];
    } catch(Throwable $e) {return $result;}
    return $result;
}
function cms_wysiwyg_settings(): array {
    $s=sps_storage_json_read(sps_data_path('config/editors.json'),['enabled'=>[]]);
    $enabled=cms_module_action_names($s['enabled']??[]);
    if (array_diff($enabled,array_keys(cms_wysiwyg_catalog()))) throw new RuntimeException('Invalid editor settings.');
    sort($enabled,SORT_STRING);
    return ['enabled'=>$enabled];
}
function cms_wysiwyg_model(): array {
    $s=cms_wysiwyg_settings();$rows=[];
    foreach(cms_wysiwyg_catalog() as $id=>$spec) $rows[]=cms_wysiwyg_assets($id)+['enabled'=>in_array($id,$s['enabled'],true)];
    return ['rows'=>$rows,'revision'=>hash('sha256',json_encode($s,JSON_THROW_ON_ERROR))];
}
function cms_wysiwyg_active(): array {
    try {
        $out=[];
        foreach(cms_wysiwyg_settings()['enabled'] as $id) if (cms_wysiwyg_assets($id)['ready']) $out[]=$id;
        return $out;
    } catch(Throwable $e) {error_log('CMS: alternate editor configuration unavailable');return [];}
}
function cms_wysiwyg_save($value,$revision): void {
    $enabled=cms_module_action_names($value);
    foreach($enabled as $id) if (!cms_wysiwyg_assets($id)['ready']) throw new DomainException('Editor package unavailable.');
    sort($enabled,SORT_STRING);
    $path=sps_data_path('config/editors.json');$lock=sps_storage_lock($path.'.lock',true);
    try {
        if (!is_string($revision)||!hash_equals(hash('sha256',json_encode(cms_wysiwyg_settings(),JSON_THROW_ON_ERROR)),$revision))
            throw new DomainException('Editor settings changed.');
        sps_storage_json_write($path,['enabled'=>$enabled]);
    } finally {fclose($lock);}
}
