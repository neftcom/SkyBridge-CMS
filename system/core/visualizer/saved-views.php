<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/view.php';
require_once dirname(__DIR__).'/module-store.php';
// One core configuration record, using existing logical storage and its
// revision/write barrier. No scenes, data-source inputs, credentials,
// arbitrary operation calls or grants are persisted by this service.
function cms_visualizer_saved_address(): array {
    $a=cms_store_address(sps_data_path('config/visualizer.json'));
    if(!$a||$a['space']!=='core'||$a['key']!=='visualizer.json')
        throw new LogicException('Visualizer settings address unavailable.');
    return $a;
}
function cms_visualizer_saved_slot($slot): string {
    if(!is_string($slot)||!preg_match('/^[a-z][a-z0-9-]{0,47}$/D',$slot))
        throw new InvalidArgumentException('visualizer_saved_slot');
    return $slot;
}
function cms_visualizer_saved_entry(array $entry): array {
    cms_visualizer_keys($entry,['scene_sha256','view']);
    if(!is_string($entry['scene_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$entry['scene_sha256'])||!is_array($entry['view']))
        throw new InvalidArgumentException('visualizer_saved_entry');
    $v=$entry['view'];
    cms_visualizer_keys($v,['x','y','width','height','visible_layers','selected','selection_scene_sha256']);
    foreach(['x','y','width','height'] as $k)
        $v[$k]=cms_visualizer_number($v[$k],in_array($k,['width','height'],true)?1:0,8192);
    $seen=[];
    foreach(cms_visualizer_list($v['visible_layers'],64) as $id) cms_visualizer_id($id,$seen);
    if($v['selected']===null) {
        if($v['selection_scene_sha256']!==null) throw new InvalidArgumentException('visualizer_saved_selection');
    } else {
        $one=[];cms_visualizer_id($v['selected'],$one);
        if($v['selection_scene_sha256']!==$entry['scene_sha256'])
            throw new InvalidArgumentException('visualizer_saved_selection');
    }
    return ['scene_sha256'=>$entry['scene_sha256'],'view'=>$v];
}
function cms_visualizer_saved_decode(?string $raw): array {
    if($raw===null) return [];
    if(strlen($raw)>262144) throw new InvalidArgumentException('visualizer_saved_budget');
    $r=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($r)) throw new InvalidArgumentException('visualizer_saved_format');
    cms_visualizer_keys($r,['format','slots']);
    if($r['format']!==1||!is_array($r['slots'])||count($r['slots'])>32)
        throw new InvalidArgumentException('visualizer_saved_format');
    $out=[];
    foreach($r['slots'] as $slot=>$entry) {
        if(!is_array($entry)) throw new InvalidArgumentException('visualizer_saved_entry');
        $out[cms_visualizer_saved_slot($slot)]=cms_visualizer_saved_entry($entry);
    }
    ksort($out,SORT_STRING);return $out;
}
function cms_visualizer_saved_snapshot(PDO $db): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()) throw new LogicException('Visualizer settings snapshot required.');
    $row=cms_store_record_snapshot($db,cms_visualizer_saved_address());
    return ['revision'=>$row['revision'],'slots'=>cms_visualizer_saved_decode($row['payload'])];
}
function cms_visualizer_saved_restore(array $authorizedScene,?array $entry): array {
    $s=cms_visualizer_scene($authorizedScene);$default=cms_visualizer_default_view($s);
    if($entry===null) return ['state'=>'default','view'=>$default];
    $entry=cms_visualizer_saved_entry($entry);
    if(!hash_equals(hash('sha256',cms_visualizer_scene_bytes($s)),$entry['scene_sha256']))
        return ['state'=>'stale','view'=>$default];
    return ['state'=>'restored','view'=>cms_visualizer_view($s,$entry['view'])];
}
// The trusted caller supplies the currently authorized scene, never the
// client. CAS is checked under the common database writer reservation.
function cms_visualizer_saved_write_inside(PDO $db,string $slot,int $expectedRevision,array $authorizedScene,?array $entry): array {
    cms_module_api_assert_internal(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'');
    if(!$db->inTransaction()) throw new LogicException('Visualizer settings transaction required.');
    $slot=cms_visualizer_saved_slot($slot);
    if($expectedRevision<0) throw new InvalidArgumentException('visualizer_saved_revision');
    $s=cms_visualizer_scene($authorizedScene);
    $next=null;
    if($entry!==null) {
        $entry=cms_visualizer_saved_entry($entry);
        $r=cms_visualizer_saved_restore($s,$entry);
        if($r['state']!=='restored') throw new DomainException('visualizer_saved_scene_changed');
        $next=['scene_sha256'=>$entry['scene_sha256'],'view'=>$r['view']];
    }
    cms_store_reserve_inside($db);
    $before=cms_visualizer_saved_snapshot($db);
    if($before['revision']!==$expectedRevision) throw new DomainException('visualizer_saved_revision_changed');
    $slots=$before['slots'];
    if($next===null) unset($slots[$slot]);else $slots[$slot]=$next;
    if(count($slots)>32) throw new InvalidArgumentException('visualizer_saved_budget');
    ksort($slots,SORT_STRING);
    if($slots!==$before['slots']) cms_store_write_inside($db,cms_visualizer_saved_address(),
        json_encode(['format'=>1,'slots'=>(object)$slots],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    return cms_visualizer_saved_snapshot($db);
}
