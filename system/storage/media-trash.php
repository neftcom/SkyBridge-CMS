<?php
require_once dirname(__DIR__).'/core/locale.php';
require_once dirname(__DIR__).'/core/access.php';
require_once dirname(__DIR__).'/database/adapter.php';
require_once __DIR__.'/media-usage.php';
require_once __DIR__.'/media-location.php';

// A trashed node retains the same immutable identity, subtree and versions.
// Bind the review to the current path as well as the node revision: a parent
// folder may have been renamed without changing the deleted leaf's revision.
function cms_media_trash_token(array $entry): string {
    $id=cms_file_id128($entry['id']);
    $digest=hash('sha256',json_encode(['cms.media.trash.restore.v1',$id,$entry['relative'],$entry['removed'],
        $entry['type'],$entry['revision']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    return $id.':'.$digest;
}
function cms_media_trash_entry(PDO $db,string $id): array {
    $trail=cms_media_record_lineage($db,$id,true);$row=end($trail);
    if ($row['deleted_at']===null) throw new DomainException('Media trash resource unavailable.');
    return ['id'=>$id,'relative'=>implode('/',array_column($trail,'name')),'removed'=>(int)$row['deleted_at'],
        'type'=>$row['kind']==='folder'?'directory':'file','revision'=>(int)$row['revision']];
}
function sps_trash_read(string $id): array {
    return cms_media_snapshot(null,static fn(PDO $db)=>cms_media_trash_entry($db,$id))??throw new DomainException('Media trash unavailable.');
}
// Enumerate only independently restorable roots; nested deleted nodes stay
// hidden until their ancestor is restored. A corrupt forest is not empty.
function cms_media_trash_entries_inside(PDO $db): array {
    cms_file_record_transaction($db);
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
    usort($entries,static fn($a,$b)=>($b['removed']<=>$a['removed'])?:strcmp($a['relative'],$b['relative'])?:strcmp($a['id'],$b['id']));
    return ['entries'=>$entries,'errors'=>$errors];
}
function sps_trash_entries(): array {
    return cms_media_snapshot(null,'cms_media_trash_entries_inside')??throw new DomainException('Media trash unavailable.');
}
function sps_trash_move(array $paths): array {
    // All selected nodes and dependencies validated before any mutation.
    return cms_media_admin_write(static function(PDO $db)use($paths){
        $selected=sps_usage_assert_movable_inside($db,DR,$paths);$done=[];
        foreach($selected as $row) {cms_media_record_trash_inside($db,$row['node_id'],(int)$row['revision'],false);$done[]=$row['node_id'];}
        return ['moved'=>$done,'error'=>''];
    });
}
// The size is a single submitted page, not a limit on the trash or its
// history. Every independently restorable root can be reviewed and selected.
function cms_media_trash_selection($tokens): array {
    if (!is_array($tokens)||!array_is_list($tokens)||!$tokens||count($tokens)>200)
        throw new InvalidArgumentException(cms_mt('file_manager','select_trash'));
    $wanted=[];
    foreach($tokens as $token) {
        if (!is_string($token)||!preg_match('/^([a-f0-9]{32}):[a-f0-9]{64}$/D',$token,$m)||isset($wanted[$m[1]]))
            throw new InvalidArgumentException(cms_mt('file_manager','select_trash'));
        $wanted[$m[1]]=$token;
    }
    return $wanted;
}
// Owner-authorized atomic restore. Every selected identity, reviewed path,
// revision and destination must still match before the first write. The
// underlying revision CAS and unique live names remain authoritative.
function cms_media_trash_restore_inside(PDO $db,int $actor,array $tokens): array {
    cms_file_record_transaction($db);$wanted=cms_media_trash_selection($tokens);
    cms_database_reserve_writer($db);
    if ($actor<1||!cms_access_owner($db,$actor)||!cms_access_current($db,$actor))
        throw new DomainException('Media restoration denied.');
    $entries=[];$paths=[];
    foreach($wanted as $id=>$token) {
        try {$entry=cms_media_trash_entry($db,(string)$id);}
        catch(DomainException) {throw new DomainException(cms_mt('file_manager','trash_selection_changed'));}
        $path=$entry['relative'];
        if (!hash_equals(cms_media_trash_token($entry),$token)||isset($paths[$path])||cms_media_record_by_path($db,$path)!==null)
            throw new DomainException(cms_mt('file_manager','trash_selection_changed'));
        $entries[]=$entry;$paths[$path]=true;
    }
    foreach($entries as $entry) cms_media_record_trash_inside($db,$entry['id'],$entry['revision'],true);
    return array_column($entries,'relative');
}
function sps_trash_restore(array $tokens): array {
    return cms_media_admin_write(static fn(PDO $db,int $actor)=>cms_media_trash_restore_inside($db,$actor,$tokens));
}
