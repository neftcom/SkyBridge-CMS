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
// Read all selected snapshots through one reader; only the declared fields
// and selected IDs are loaded. The public path can isolate malformed items,
// but an editorial write requires every item to be valid before mutating.
function cms_media_catalog_snapshots(PDO $db,string $site,string $module,array $ids,bool $isolate=false): iterable {
    if (!$db->inTransaction()) throw new LogicException('Media catalog snapshot required.');
    $wanted=[];
    foreach($ids as $id) {
        if (!is_string($id)||!preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)) {
            if ($isolate) continue;
            throw new InvalidArgumentException('Invalid material identity.');
        }
        $wanted[$id]=true;
    }
    if (!$wanted) return;
    $p=cms_module_package($module);$cap=$p['capabilities']['media']??null;$prefix=cms_module_prefix($module);
    $installed=cms_module_installed($db,$module);
    if (($cap['source']??null)!=='catalog'||$p['storage']!=='records'||!$installed
        ||$installed['storage']!=='records'||$installed['table_prefix']!==$prefix)
        throw new RuntimeException('Invalid media catalog storage.');
    $space='module:'.$module;
    // Payloads belong to one batch at a time, not to the whole catalogue.
    foreach(array_chunk(array_keys($wanted),400) as $batch) {
        $snapshots=[];$keys=[];
        foreach($batch as $id) $snapshots[$id]=['id'=>(string)$id,'site'=>$site,'row'=>null,'records'=>[]];
        $in=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,'SELECT item_id,fields_json FROM '.$prefix."record_rows WHERE space=? AND record_key=? AND item_id IN ($in)",[$space,'list.dat',...array_map('strval',$batch)]) as $r) {
            $id=$r['item_id'];
            try {
                $row=json_decode($r['fields_json'],true,32,JSON_THROW_ON_ERROR);
                if ($row!==null&&(!is_array($row)||!array_is_list($row)||($row[0]??null)!==$id))
                    throw new RuntimeException('Invalid media catalog row.');
                $snapshots[$id]['row']=$row;
            } catch(Throwable $e) {
                if (!$isolate) throw $e;
                unset($snapshots[$id]);error_log('CMS: file reference provider unavailable: '.$module);
            }
        }
        foreach($snapshots as $id=>$snapshot) foreach($cap['records'] as $pattern)
            $keys[str_replace('{id}',(string)$id,$pattern)]=true;
        $found=[];
        foreach(array_chunk(array_keys($keys),400) as $fields) {
            $in=implode(',',array_fill(0,count($fields),'?'));
            foreach(cms_query($db,'SELECT record_key,format,payload FROM '.$prefix."records WHERE space=? AND record_key IN ($in)",[$space,...$fields]) as $r) {
                $key=$r['record_key'];unset($r['record_key']);$found[$key]=$r;
            }
        }
        // Preserve each manifest's declared field order and the original row shape.
        foreach($snapshots as $id=>$snapshot) {
            foreach($cap['records'] as $pattern) {
                $key=str_replace('{id}',(string)$id,$pattern);
                if (isset($found[$key])) $snapshot['records'][$key]=$found[$key];
            }
            yield $id=>$snapshot;
        }
    }
}
function cms_media_catalog_snapshot(PDO $db,string $site,string $module,string $id): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_media_catalog_snapshot($db,$site,$module,$id));
    return iterator_to_array(cms_media_catalog_snapshots($db,$site,$module,[$id]))[$id];
}
function cms_media_catalog_refs_many(PDO $db,string $site,string $module,array $ids,bool $rendered,bool $isolate=false): array {
    if (!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_media_catalog_refs_many($db,$site,$module,$ids,$rendered,$isolate));
    if (!$ids) return [];
    $provider=cms_media_catalog_provider($module);$out=[];
    foreach(cms_media_catalog_snapshots($db,$site,$module,$ids,$isolate) as $id=>$snapshot) {
        try {$refs=$provider($snapshot,$rendered);if (!is_array($refs)) throw new RuntimeException('Invalid media provider result.');$out[$id]=$refs;}
        catch(Throwable $e) {if (!$isolate) throw $e;error_log('CMS: file reference provider unavailable: '.$module);}
    }
    return $out;
}
function cms_media_catalog_refs(PDO $db,string $site,string $module,string $id,bool $rendered): array {
    return cms_media_catalog_refs_many($db,$site,$module,[$id],$rendered)[$id];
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
    if ($changed) cms_media_owners_replace_inside($db,$id,'catalog',
        cms_media_catalog_refs_many($db,$a['site'],$id,array_map('strval',array_unique($changed)),false));
}
