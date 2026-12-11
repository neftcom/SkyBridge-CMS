<?php
// SPDX-License-Identifier: MIT
// Deployment-owned optional core libraries. No module registry, no uploaded
// code, no dynamic path supplied by a browser, AI or site content.
// The catalogue describes known service contracts even when code is absent.
require_once __DIR__.'/component-settings-format.php';
function cms_core_block_release_valid($value): bool {
    return is_string($value)&&preg_match('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)$/D',$value)===1;
}
// Deterministic topological order of the requested roots and their complete
// dependency closure. The supplied catalogue is trusted deployment metadata.
function cms_core_service_block_order(array $ids,?array $blocks=null): array {
    $blocks??=cms_core_service_blocks();$visiting=[];$done=[];$out=[];
    $visit=static function(string $id)use(&$visit,$blocks,&$visiting,&$done,&$out): void {
        if(isset($done[$id])) return;
        if(isset($visiting[$id])) throw new InvalidArgumentException('Cyclic thematic block dependency: '.$id);
        if(!isset($blocks[$id])) throw new InvalidArgumentException('Unknown thematic block dependency: '.$id);
        $visiting[$id]=true;
        $needs=array_keys($blocks[$id]['dependencies']);sort($needs,SORT_STRING);
        foreach($needs as $need) $visit($need);
        unset($visiting[$id]);$done[$id]=true;$out[]=$id;
    };
    foreach($ids as $id) if(!is_string($id)) throw new InvalidArgumentException('Invalid thematic block ID.');
    sort($ids,SORT_STRING);
    foreach($ids as $id) $visit($id);
    return $out;
}
// Current format only. Known-but-unselected contracts may have no code,
// but their dependency metadata must still be coherent and acyclic.
function cms_core_service_block_validate(array $m): array {
    if(count($m)!==3||($m['format']??null)!==2||!is_array($m['blocks']??null)||
        !is_array($m['selected']??null)||!array_is_list($m['selected']))
        throw new RuntimeException('Invalid core service block catalogue.');
    foreach($m['blocks'] as $id=>$row) {
        if(!is_string($id)||!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$id)||
            !is_array($row)||array_diff(array_keys($row),['api','version','operations','dependencies','settings','assets','sources'])||($row['api']??null)!==1||!is_array($row['operations']??null)||
            !is_array($row['dependencies']??null)||!cms_core_block_release_valid($row['version']??null))
            throw new RuntimeException('Invalid core service block descriptor.');
        if(array_key_exists('sources',$row)) {
            $sources=$row['sources'];
            if(!is_array($sources)||!array_is_list($sources)||!$sources||count($sources)>64)
                throw new InvalidArgumentException('Invalid thematic block sources.');
            foreach($sources as $source)
                if(!is_string($source)||!preg_match('/^[a-z][a-z0-9_-]*\.php$/D',$source)||
                    in_array($source,['service.php','api.php'],true))
                    throw new InvalidArgumentException('Invalid thematic block source path.');
            if(count(array_unique($sources))!==count($sources)) throw new InvalidArgumentException('Duplicate thematic block source.');
        }
        if(array_key_exists('assets',$row)) {
            $assets=$row['assets'];
            if(!is_array($assets)||!array_is_list($assets)||!$assets||count($assets)>64)
                throw new InvalidArgumentException('Invalid thematic block assets.');
            foreach($assets as $asset) if(!is_string($asset)||$asset==='block.json'||!preg_match('/^[a-z][a-z0-9_-]*\.json$/D',$asset))
                throw new InvalidArgumentException('Invalid thematic block asset path.');
            if(count(array_unique($assets))!==count($assets)) throw new InvalidArgumentException('Duplicate thematic block asset.');
        }
        if(array_key_exists('settings',$row)) $m['blocks'][$id]['settings']=cms_component_settings_contract($row['settings']);
        foreach($row['operations'] as $name=>$op)
            if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_]*$/D',$name)||!is_array($op)||
                !is_int($op['version']??null)||$op['version']<1)
                throw new InvalidArgumentException('Invalid thematic operation version: '.$id);
    }
    foreach($m['blocks'] as $id=>$row) foreach($row['dependencies'] as $need=>$pin) {
        $dep=$m['blocks'][$need]??null;
        if(!is_string($need)||$need===$id||!$dep||!is_array($pin)||count($pin)!==3||
            !is_int($pin['api']??null)||$pin['api']<1||!cms_core_block_release_valid($pin['min_version']??null)||
            !is_array($pin['operations']??null)||!$pin['operations'])
            throw new InvalidArgumentException('Invalid thematic block dependency: '.$id);
        if($dep['api']!==$pin['api']||version_compare($dep['version'],$pin['min_version'],'<'))
            throw new InvalidArgumentException('Incompatible thematic block dependency: '.$id.' -> '.$need);
        foreach($pin['operations'] as $operation=>$version)
            if(!is_string($operation)||!is_int($version)||$version<1||($dep['operations'][$operation]['version']??null)!==$version)
                throw new InvalidArgumentException('Incompatible thematic dependency operation: '.$id.' -> '.$need);
    }
    cms_core_service_block_order(array_keys($m['blocks']),$m['blocks']);
    $seen=[];
    foreach($m['selected'] as $id) {
        if(!is_string($id)||!isset($m['blocks'][$id])||isset($seen[$id]))
            throw new RuntimeException('Invalid core service block selection.');
        $seen[$id]=true;
    }
    return $m;
}
function cms_core_service_block_catalogue(): array {
    static $catalogue=null;
    if($catalogue!==null) return $catalogue;
    $path=__DIR__.'/service-blocks.json';
    if(realpath($path)!==$path||!is_file($path)||!is_readable($path)) throw new RuntimeException('Core service block catalogue unavailable.');
    $raw=file_get_contents($path);
    if($raw===false) throw new RuntimeException('Core service block catalogue unavailable.');
    $m=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($m)) throw new RuntimeException('Invalid core service block catalogue.');
    if (($m['format']??null)!==2 || !is_array($m['blocks']??null) || !is_array($m['selected']??null))
        throw new RuntimeException('Invalid core service block catalogue.');
    $folder=__DIR__.'/service-blocks';
    $paths=glob($folder.'/*/block.json');
    if ($paths===false) throw new RuntimeException('Cannot enumerate thematic block manifests.');
    foreach ($paths as $manifest) {
        $id=basename(dirname($manifest));
        if (realpath($manifest)!==$manifest || !is_file($manifest) || !is_readable($manifest))
            throw new RuntimeException('Invalid thematic block manifest path.');
        $row=json_decode(file_get_contents($manifest),true,32,JSON_THROW_ON_ERROR);
        if (!is_array($row) || ($row['format']??null)!==1 || ($row['id']??null)!==$id ||
            !cms_core_block_release_valid($row['version']??null))
            throw new RuntimeException('Invalid thematic block manifest identity.');
        unset($row['id'],$row['format']);
        $base=$m['blocks'][$id]??null;
        if ($base===null) $m['selected'][]=$id;
        elseif (version_compare($row['version'],$base['version'],'<') ||
            ($row['version']===$base['version'] && $row!=$base))
            throw new RuntimeException('Conflicting thematic block release: '.$id);
        $m['blocks'][$id]=$row;
    }
    return $catalogue=cms_core_service_block_validate($m);
}
function cms_core_service_blocks(): array {return cms_core_service_block_catalogue()['blocks'];}
function cms_core_service_block_selection(): array {return cms_core_service_block_catalogue()['selected'];}
// Distribution selection is the verified availability ceiling; the site's
// logical configuration may choose a subset. Never change deployed code here.
function cms_core_site_block_selection(?PDO $db=null): array {
    $deployed=cms_core_service_block_selection();
    if($db===null) {
        if(!defined('DR')||!function_exists('cms_db_exists')||!cms_db_exists()) return $deployed;
        $db=cms_db();
    }
    $raw=$db->query("SELECT payload FROM core_records WHERE space='core' AND record_key='site-profile.json'")->fetchColumn();
    if($raw===false) return $deployed;
    $p=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($p)) throw new RuntimeException('Invalid site profile.');
    if(!array_key_exists('core_blocks',$p)) return $deployed;
    $selected=$p['core_blocks'];
    if(!is_array($selected)||!array_is_list($selected)) throw new RuntimeException('Invalid site thematic block selection.');
    $seen=[];
    foreach($selected as $id) {
        if(!is_string($id)||!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$id)||isset($seen[$id]))
            throw new RuntimeException('Invalid site thematic block selection.');
        $seen[$id]=true;
    }
    return $selected;
}
function cms_core_service_block_member(string $id): string {
    if(!isset(cms_core_service_blocks()[$id])) throw new InvalidArgumentException('Unknown core service block.');
    return 'system/core/service-blocks/'.$id.'/service.php';
}
function cms_core_service_block_files(string $id): array {
    $entry=cms_core_service_block_member($id);
    $block=cms_core_service_blocks()[$id];$files=$block['operations']?[$entry,dirname($entry).'/api.php']:[$entry];
    $manifest=dirname($entry).'/block.json';
    if (is_file(dirname(__DIR__,2).'/'.$manifest)) $files[]=$manifest;
    foreach($block['sources']??[] as $source) $files[]=dirname($entry).'/'.$source;
    foreach($block['assets']??[] as $asset) $files[]=dirname($entry).'/'.$asset;
    return $files;
}
function cms_core_service_block_code_state(string $id): string {
    foreach(cms_core_service_block_files($id) as $relative) {
        $path=dirname(__DIR__,2).'/'.$relative;
        clearstatcache(true,$path);
        if(is_link($path)) return 'invalid';
        if(!is_file($path)) return 'missing';
        if(realpath($path)!==$path||!is_readable($path)) return 'invalid';
    }
    return 'ready';
}
// Check the complete closure in dependency order, without executing any PHP.
function cms_core_service_block_report(array $ids,array $selected): array {
    $known=cms_core_service_blocks();$out=[];$enabled=array_fill_keys($selected,true);
    foreach(cms_core_service_block_order($ids,$known) as $id) {
        $code=cms_core_service_block_code_state($id);$dependencies=[];
        foreach($known[$id]['dependencies'] as $need=>$pin) $dependencies[$need]=$out[$need]['state'];
        $state=!isset($enabled[$id])?'disabled':$code;
        if($state==='ready'&&in_array(false,array_map(static fn($v)=>$v==='ready',$dependencies),true))
            $state='dependency_unavailable';
        $out[$id]=['state'=>$state,'selected'=>isset($enabled[$id]),'code'=>$code,'dependencies'=>$dependencies];
    }
    return $out;
}
function cms_core_service_block_require_selection(array $selected,?array $ceiling=null): array {
    if(!array_is_list($selected)||count($selected)!==count(array_unique($selected,SORT_REGULAR)))
        throw new InvalidArgumentException('Invalid thematic block selection.');
    $ordered=cms_core_service_block_order($selected);
    if($ceiling!==null&&array_diff($selected,$ceiling))
        throw new DomainException('Selected thematic block unavailable in distribution.');
    $report=cms_core_service_block_report($selected,$selected);
    foreach($report as $id=>$row) if($row['state']!=='ready')
        throw new DomainException('Selected thematic block unavailable: '.$id.'; '.$row['state']);
    return $ordered;
}
function cms_core_service_block_state(string $id,?PDO $db=null): string {
    // Pure nested API calls share one deployment/site admission snapshot.
    // Direct health/installation reads and independent dispatches stay live.
    $scope=function_exists('cms_core_block_read_scope')?cms_core_block_read_scope():null;
    if($scope===null||$scope['db']!==$db) {
        $selected=array_values(array_intersect(cms_core_service_block_selection(),cms_core_site_block_selection($db)));
        return cms_core_service_block_report([$id],$selected)[$id]['state'];
    }
    $memo=$scope['admission'];
    if(!isset($memo->states[$id])) {
        $memo->selected??=array_values(array_intersect(cms_core_service_block_selection(),cms_core_site_block_selection($db)));
        foreach(cms_core_service_block_report([$id],$memo->selected) as $block=>$row)
            $memo->states[$block]=$row['state'];
    }
    return $memo->states[$id];
}
function cms_core_service_block_required_states(array $uses): array {
    $ids=array_values(array_intersect($uses,array_keys(cms_core_service_blocks())));
    if(!$ids) return [];
    $selected=array_values(array_intersect(cms_core_service_block_selection(),cms_core_site_block_selection()));
    $report=cms_core_service_block_report($ids,$selected);$states=[];
    foreach($ids as $id) $states[$id]=$report[$id]['state'];
    return $states;
}
function cms_core_service_blocks_ready(array $uses): bool {
    foreach(cms_core_service_block_required_states($uses) as $state) if($state!=='ready') return false;
    return true;
}
function cms_core_service_block_caller(string $file,?string $root=null): ?string {
    $prefix=rtrim($root??dirname(__DIR__,2),'/').'/system/core/service-blocks/';
    if(!str_starts_with($file,$prefix)) return null;
    return preg_match('~^([^/]+)/~D',substr($file,strlen($prefix)),$m)?$m[1]:null;
}
function cms_core_service_block_load(string $id,?PDO $db=null): void {
    if(cms_core_service_block_caller(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'')!==null)
        throw new DomainException('Direct thematic peer loading is forbidden.');
    if(cms_core_service_block_state($id,$db)!=='ready') throw new RuntimeException('Core service block unavailable: '.$id);
    $entry=cms_core_service_block_member($id);$root=dirname(__DIR__,2).'/';
    require_once $root.$entry;
    foreach(cms_core_service_blocks()[$id]['sources']??[] as $source)
        require_once $root.dirname($entry).'/'.$source;
}
// Reuse module health's existing required-file projection; a missing
// optional core service must not invalidate unrelated module manifests.
function cms_core_service_block_members(array $uses): array {
    $out=[];
    $ids=array_values(array_intersect($uses,array_keys(cms_core_service_blocks())));
    foreach(cms_core_service_block_order($ids) as $id) array_push($out,...cms_core_service_block_files($id));
    return array_values(array_unique($out));
}


require_once __DIR__.'/service-block-modules.php';
