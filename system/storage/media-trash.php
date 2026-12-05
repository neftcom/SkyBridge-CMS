<?php
require_once dirname(__DIR__).'/core/locale.php';
require_once __DIR__.'/media-usage.php';
require_once __DIR__.'/media-location.php';

// A trashed node retains the same immutable identity, subtree and versions.
function cms_media_trash_entry(PDO $db,string $id): array {
    $trail=cms_media_record_lineage($db,$id,true);$row=end($trail);
    if ($row['deleted_at']===null) throw new DomainException('Media trash resource unavailable.');
    return ['id'=>$id,'relative'=>implode('/',array_column($trail,'name')),'removed'=>(int)$row['deleted_at'],
        'type'=>$row['kind']==='folder'?'directory':'file','revision'=>(int)$row['revision']];
}
function sps_trash_read(string $id): array {
    return cms_media_snapshot(null,static fn(PDO $db)=>cms_media_trash_entry($db,$id))??throw new DomainException('Media trash unavailable.');
}
function sps_trash_entries(): array {
    return cms_media_snapshot(null,static function(PDO $db){
        $entries=[];$errors=[];
        $rows=cms_query($db,'SELECT node_id,parent_id,name,kind,deleted_at,revision FROM core_workspace_nodes WHERE workspace_id=? ORDER BY node_id',[CMS_MEDIA_WORKSPACE]);
        $hidden=[];
        foreach(cms_file_tree_from_rows($rows,null,false,true) as $row) {
            if (isset($hidden[$row['parent_id']??''])) {$hidden[$row['node_id']]=true;continue;}
            if ($row['deleted_at']===null) continue;
            $hidden[$row['node_id']]=true;
            $entries[]=['id'=>$row['node_id'],'relative'=>$row['tree_path'],'removed'=>(int)$row['deleted_at'],
                'type'=>$row['kind']==='folder'?'directory':'file','revision'=>(int)$row['revision']];
        }
        usort($entries,static fn($a,$b)=>($b['removed']<=>$a['removed'])?:strcmp($a['id'],$b['id']));
        return ['entries'=>$entries,'errors'=>$errors];
    })??['entries'=>[],'errors'=>[]];
}
function sps_trash_move(array $paths): array {
    // All selected nodes and dependencies validated before any mutation.
    return cms_media_admin_write(static function(PDO $db)use($paths){
        $selected=sps_usage_assert_movable_inside($db,DR,$paths);$done=[];
        foreach($selected as $row) {cms_media_record_trash_inside($db,$row['node_id'],(int)$row['revision'],false);$done[]=$row['node_id'];}
        return ['moved'=>$done,'error'=>''];
    });
}
function sps_trash_restore(string $id): string {
    return cms_media_admin_write(static function(PDO $db)use($id){
        $entry=cms_media_trash_entry($db,$id);cms_media_record_trash_inside($db,$id,$entry['revision'],true);return $entry['relative'];
    });
}
