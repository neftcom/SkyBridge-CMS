<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/locale.php';

// Only local, reviewed distributions. A web form cannot install executable
// JavaScript or choose an arbitrary URL. The native editor is never disabled.
function cms_wysiwyg_catalog(): array {
    return [
        'jodit'=>['name'=>'Jodit','major'=>4,'js'=>'es2021/jodit.min.js','css'=>'es2021/jodit.min.css'],
        'suneditor'=>['name'=>'SunEditor','major'=>3,'js'=>'dist/suneditor.min.js','css'=>'dist/suneditor.min.css']
    ];
}
function cms_wysiwyg_assets(string $id,?string $root=null): array {
    $spec=cms_wysiwyg_catalog()[$id]??throw new InvalidArgumentException('Unknown editor.');
    $relative='vendor/'.$id;
    $dir=($root??dirname(__DIR__,2)).'/'.$relative;
    $result=$spec+['id'=>$id,'ready'=>false,'directory'=>$relative,'version'=>'','fingerprint'=>''];
    if (!is_dir($dir)||realpath($dir)!==$dir) return $result;
    $manifest=$dir.'/package.json';
    if (!is_file($manifest)||realpath($manifest)!==$manifest||filesize($manifest)>131072) return $result;
    try {
        $raw=file_get_contents($manifest);
        $m=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($m)||($m['name']??null)!==$id||($m['license']??null)!=='MIT'||
            !is_string($m['version']??null)||!preg_match('/^'.$spec['major'].'\.\d+\.\d+$/D',$m['version'])) return $result;
        // Keep the original distribution's license and file names unchanged.
        $license=null;
        foreach(['LICENSE','LICENSE.md','LICENSE.txt','LICENSE-MIT','LICENSE-MIT.txt'] as $name) {
            $p=$dir.'/'.$name;
            if (is_file($p)&&realpath($p)===$p&&is_readable($p)&&filesize($p)>0) {$license=$name;break;}
        }
        if ($license===null) return $result;
        $hashes=['package.json'=>hash('sha256',$raw)];
        foreach([$spec['js'],$spec['css'],$license] as $file) {
            $path=$dir.'/'.$file;
            if (!is_file($path)||realpath($path)!==$path||!is_readable($path)||filesize($path)===0) return $result;
            $hash=hash_file('sha256',$path);
            if ($hash===false) return $result;
            $hashes[$file]=$hash;
        }
        $result['ready']=true;$result['version']=$m['version'];
        $result['fingerprint']=hash('sha256',json_encode($hashes,JSON_THROW_ON_ERROR));
    } catch(Throwable $e) {return $result;}
    return $result;
}
function cms_wysiwyg_fingerprint_matches(array $asset,$fingerprint): bool {
    return $asset['ready']&&is_string($fingerprint)&&preg_match('/^[a-f0-9]{64}$/D',$fingerprint)===1&&hash_equals($asset['fingerprint'],$fingerprint);
}
function cms_wysiwyg_settings(): array {
    $s=sps_storage_json_read(sps_data_path('config/editors.json'),['enabled'=>[],'fingerprints'=>[]]);
    $enabled=cms_module_action_names($s['enabled']??[]);
    if (array_diff($enabled,array_keys(cms_wysiwyg_catalog()))) throw new RuntimeException('Invalid editor settings.');
    sort($enabled,SORT_STRING);
    $fingerprints=$s['fingerprints']??[];
    if (!is_array($fingerprints)||array_diff_key($fingerprints,array_fill_keys($enabled,true))) throw new RuntimeException('Invalid editor fingerprints.');
    foreach($fingerprints as $hash) if (!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)) throw new RuntimeException('Invalid editor fingerprint.');
    ksort($fingerprints,SORT_STRING);
    return ['enabled'=>$enabled,'fingerprints'=>$fingerprints];
}
function cms_wysiwyg_model(): array {
    $s=cms_wysiwyg_settings();$rows=[];
    foreach(cms_wysiwyg_catalog() as $id=>$spec) {
        $asset=cms_wysiwyg_assets($id);
        $rows[]=$asset+['enabled'=>in_array($id,$s['enabled'],true),'approved'=>cms_wysiwyg_fingerprint_matches($asset,$s['fingerprints'][$id]??null)];
    }
    return ['rows'=>$rows,'revision'=>hash('sha256',json_encode($s,JSON_THROW_ON_ERROR))];
}
function cms_wysiwyg_active(): array {
    try {
        $out=[];
        $settings=cms_wysiwyg_settings();
        foreach($settings['enabled'] as $id) if (cms_wysiwyg_fingerprint_matches(cms_wysiwyg_assets($id),$settings['fingerprints'][$id]??null)) $out[]=$id;
        return $out;
    } catch(Throwable $e) {error_log('CMS: alternate editor configuration unavailable');return [];}
}
function cms_wysiwyg_save($value,$revision): void {
    $enabled=cms_module_action_names($value);
    $fingerprints=[];
    sort($enabled,SORT_STRING);
    $path=sps_data_path('config/editors.json');$lock=sps_storage_lock($path.'.lock',true);
    try {
        if (!is_string($revision)||!hash_equals(hash('sha256',json_encode(cms_wysiwyg_settings(),JSON_THROW_ON_ERROR)),$revision))
            throw new DomainException('Editor settings changed.');
        foreach($enabled as $id) {
            $asset=cms_wysiwyg_assets($id);
            if (!$asset['ready']) throw new DomainException('Editor package unavailable.');
            $fingerprints[$id]=$asset['fingerprint'];
        }
        ksort($fingerprints,SORT_STRING);
        sps_storage_json_write($path,['enabled'=>$enabled,'fingerprints'=>$fingerprints]);
    } finally {fclose($lock);}
}
