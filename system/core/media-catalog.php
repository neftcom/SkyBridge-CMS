<?php
require_once __DIR__.'/media-references.php';

// Fixed provider path follows the reviewed package identity, never a path
// or callable supplied by a stored record or a manifest.
function cms_media_catalog_provider(string $id): callable {
    static $providers=[];
    if (isset($providers[$id])) return $providers[$id];
    $cap=cms_module_capabilities($id)['media']??null;
    if (($cap['source']??null)!=='catalog') throw new LogicException('Missing catalog media contract.');
    $path=cms_module_code_root().'/'.$id.'/media.php';
    if (!is_file($path)||realpath($path)!==$path) throw new RuntimeException('Missing catalog media provider.');
    $provider=require $path;
    if (!is_callable($provider)) throw new RuntimeException('Invalid catalog media provider.');
    return $providers[$id]=$provider;
}
function cms_media_catalog_key(array $cap,string $key): ?string {
    foreach($cap['records']??[] as $pattern) {
        [$prefix,$suffix]=explode('{id}',$pattern,2);
        if (!str_starts_with($key,$prefix)||!str_ends_with($key,$suffix)||strlen($key)<=strlen($prefix)+strlen($suffix)) continue;
        $id=substr($key,strlen($prefix),-strlen($suffix));
        if (preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)) return $id;
    }
    return null;
}
function cms_media_catalog_snapshot(PDO $db,string $site,string $module,string $id): array {
    if (!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)) throw new InvalidArgumentException('Invalid material identity.');
    $p=cms_module_package($module);$cap=$p['capabilities']['media']??null;$prefix=cms_module_prefix($module);
    $installed=cms_module_installed($db,$module);
    if (($cap['source']??null)!=='catalog'||$p['storage']!=='records'||!$installed
        ||$installed['storage']!=='records'||$installed['table_prefix']!==$prefix)
        throw new RuntimeException('Invalid media catalog storage.');
    $space='module:'.$module;
    $raw=cms_query($db,'SELECT fields_json FROM '.$prefix.'record_rows WHERE space=? AND record_key=? AND item_id=?',
        [$space,'list.dat',$id])->fetchColumn();
    $row=$raw===false?null:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if ($row!==null&&(!is_array($row)||!array_is_list($row)||($row[0]??null)!==$id))
        throw new RuntimeException('Invalid media catalog row.');
    $records=[];$keys=array_map(static fn($pattern)=>str_replace('{id}',$id,$pattern),$cap['records']);$found=[];
    foreach(array_chunk($keys,400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,'SELECT record_key,format,payload FROM '.$prefix."records WHERE space=? AND record_key IN ($in)",[$space,...$batch]) as $r) {
            $key=$r['record_key'];unset($r['record_key']);$found[$key]=$r;
        }
    }
    // Preserve the manifest's declared field order for providers.
    foreach($keys as $key) if (isset($found[$key])) $records[$key]=$found[$key];
    return ['id'=>$id,'site'=>$site,'row'=>$row,'records'=>$records];
}
function cms_media_catalog_refs(PDO $db,string $site,string $module,string $id,bool $rendered): array {
    $provider=cms_media_catalog_provider($module);
    return $provider(cms_media_catalog_snapshot($db,$site,$module,$id),$rendered);
}
// Called after each affected logical record write, within the same transaction.
// A list reorder does not regenerate unchanged references.
function cms_media_catalog_changed(PDO $db,array $a,array $changed=[]): void {
    if (!str_starts_with($a['space'],'module:')) return;
    $id=substr($a['space'],7);
    $package=cms_module_discovery()['packages'][$id]??null;$cap=$package['capabilities']['media']??null;
    if (($cap['source']??null)!=='catalog') return;
    if ($a['key']!=='list.dat') {
        $item=cms_media_catalog_key($cap,$a['key']);
        $changed=$item===null?[]:[$item];
    }
    foreach(array_unique($changed) as $item) {
        $item=(string)$item;
        cms_media_owner_replace_inside($db,$id,'catalog',$item,cms_media_catalog_refs($db,$a['site'],$id,$item,false));
    }
}
