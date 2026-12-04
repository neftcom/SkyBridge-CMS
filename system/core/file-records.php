<?php
require_once __DIR__.'/db.php';
require_once dirname(__DIR__).'/storage/file-identity.php';
require_once dirname(__DIR__).'/storage/file-stream.php';

// Internal persistent file store. Only authorized domain writers may invoke
// mutations. Names, storage identities and version receipts are not grants.
function cms_file_record_transaction(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('File transaction required.');
}
function cms_file_record_insert_inside(PDO $db,string $workspace,string $parent,string $name,string $kind): string {
    cms_file_record_transaction($db);cms_file_id128($workspace);cms_file_id128($parent,true);
    if (!cms_file_name_valid($name)||!in_array($kind,['folder','file'],true)) throw new InvalidArgumentException('Invalid file node.');
    $node=bin2hex(random_bytes(16));$now=time();
    cms_query($db,'INSERT INTO core_workspace_nodes(workspace_id,node_id,parent_id,name,kind,head_version,created_at,updated_at)
        VALUES(?,?,?,?,?,?,?,?)',[$workspace,$node,$parent===''?null:$parent,$name,$kind,$kind==='file'?1:null,$now,$now]);
    return $node;
}
function cms_file_record_version_target(PDO $db,string $workspace,string $node,int $version,int $actor,string $mime): void {
    cms_file_record_transaction($db);cms_file_id128($workspace);cms_file_id128($node);
    if ($version<1||$actor<1||!in_array($mime,['text/plain','application/octet-stream'],true)) throw new InvalidArgumentException('Invalid file version.');
    $row=cms_query($db,'SELECT n.head_version,(SELECT max(v.version) FROM core_workspace_versions v WHERE v.workspace_id=n.workspace_id AND v.node_id=n.node_id) AS last_version
        FROM core_workspace_nodes n WHERE n.workspace_id=? AND n.node_id=? AND n.kind=\'file\' AND n.deleted_at IS NULL',[$workspace,$node])->fetch();
    if (!$row||($row['last_version']===null?($version!==1||(int)$row['head_version']!==1):((int)$row['head_version']!==(int)$row['last_version']||$version!==(int)$row['last_version']+1)))
        throw new DomainException('File version changed.');
}
function cms_file_record_write_inside(PDO $db,string $workspace,string $node,int $version,int $actor,$source,string $mime,int $limit): array {
    cms_file_record_version_target($db,$workspace,$node,$version,$actor,$mime);
    $stage=cms_file_stream_temp();
    try {
        try {$receipt=cms_file_stream_measure($source,$stage,$limit);}
        catch(LengthException $e) {throw new DomainException('Workspace storage policy exceeded.',0,$e);}
        $bytes=$receipt['bytes'];$digest=$receipt['sha256'];
        if (!rewind($stage)) throw new RuntimeException('Could not rewind file.');
        cms_query($db,'INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,?,?,?,?,?,?)',
            [$workspace,$node,$version,$mime,$bytes,$digest,$actor,time()]);
        $q=$db->prepare('INSERT INTO core_workspace_chunks(workspace_id,node_id,version,ordinal,data) VALUES(?,?,?,?,?)');
        $q->bindValue(1,$workspace,PDO::PARAM_STR);$q->bindValue(2,$node,PDO::PARAM_STR);$q->bindValue(3,$version,PDO::PARAM_INT);
        $ordinal=0;
        foreach(cms_file_stream_blocks($stage) as $part) {
            $q->bindValue(4,$ordinal++,PDO::PARAM_INT);$q->bindValue(5,$part,PDO::PARAM_LOB);$q->execute();
        }
        return ['version'=>$version,'bytes'=>$bytes,'sha256'=>$digest,'mime'=>$mime];
    } finally {fclose($stage);}
}
function cms_file_record_current(PDO $db,string $workspace,string $node): array {
    cms_file_record_transaction($db);cms_file_id128($workspace);cms_file_id128($node);
    $row=cms_query($db,'SELECT v.* FROM core_workspace_nodes n JOIN core_workspace_versions v ON v.workspace_id=n.workspace_id AND v.node_id=n.node_id AND v.version=n.head_version
        WHERE n.workspace_id=? AND n.node_id=? AND n.kind=\'file\' AND n.deleted_at IS NULL',[$workspace,$node])->fetch();
    if (!$row) throw new DomainException('File version unavailable.');
    return $row;
}
function cms_file_record_verify(PDO $db,array $row,$sink=null): void {
    $q=cms_query($db,'SELECT ordinal,data FROM core_workspace_chunks WHERE workspace_id=? AND node_id=? AND version=? ORDER BY ordinal',
        [$row['workspace_id'],$row['node_id'],(int)$row['version']]);
    $sequence=new CmsFileSequence((int)$row['bytes'],$row['sha256']);
    foreach($q as $chunk) $sequence->add((int)$chunk['ordinal'],$chunk['data'],$sink);
    $sequence->finish();
}
// Copy only an authorized current version, never a caller-selected historic
// revision. The enclosing transaction pins bytes and both logical identities.
function cms_file_record_copy_inside(PDO $db,string $from,string $source,string $to,string $node,int $actor,int $limit): array {
    $row=cms_file_record_current($db,$from,$source);$bytes=(int)$row['bytes'];
    if ($limit<0||$bytes>$limit) throw new DomainException('Workspace storage policy exceeded.');
    cms_file_record_version_target($db,$to,$node,1,$actor,$row['mime']);
    cms_file_record_verify($db,$row);
    cms_query($db,'INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,1,?,?,?,?,?)',
        [$to,$node,$row['mime'],$bytes,$row['sha256'],$actor,time()]);
    cms_query($db,'INSERT INTO core_workspace_chunks(workspace_id,node_id,version,ordinal,data)
        SELECT ?,?,1,ordinal,data FROM core_workspace_chunks WHERE workspace_id=? AND node_id=? AND version=?',[$to,$node,$from,$source,(int)$row['version']]);
    return ['version'=>1,'bytes'=>$bytes,'sha256'=>$row['sha256'],'mime'=>$row['mime']];
}
function cms_file_record_advance_inside(PDO $db,string $workspace,string $node,int $revision,int $version): void {
    cms_file_record_transaction($db);
    if (cms_query($db,'UPDATE core_workspace_nodes SET head_version=?,revision=revision+1,updated_at=? WHERE workspace_id=? AND node_id=? AND revision=? AND kind=\'file\' AND deleted_at IS NULL AND head_version=?',
        [$version,time(),$workspace,$node,$revision,$version-1])->rowCount()!==1) throw new DomainException('Workspace file changed.');
}
function cms_file_record_move_inside(PDO $db,string $workspace,string $node,int $revision,string $parent,string $name): void {
    cms_file_record_transaction($db);cms_file_id128($parent,true);
    if (!cms_file_name_valid($name)) throw new InvalidArgumentException('Invalid file node name.');
    if (cms_query($db,'UPDATE core_workspace_nodes SET parent_id=?,name=?,revision=revision+1,updated_at=? WHERE workspace_id=? AND node_id=? AND revision=? AND deleted_at IS NULL',
        [$parent===''?null:$parent,$name,time(),$workspace,$node,$revision])->rowCount()!==1) throw new DomainException('Workspace node changed.');
}
function cms_file_record_trash_inside(PDO $db,string $workspace,string $node,int $revision,bool $restore): void {
    cms_file_record_transaction($db);$now=time();
    if (cms_query($db,'UPDATE core_workspace_nodes SET deleted_at=?,revision=revision+1,updated_at=? WHERE workspace_id=? AND node_id=? AND revision=? AND deleted_at IS '.($restore?'NOT NULL':'NULL'),
        [$restore?null:$now,$now,$workspace,$node,$revision])->rowCount()!==1) throw new DomainException('Workspace node changed.');
}
// Caller supplies a validated descendants-first subtree, with ACL and trash
// checks performed before this operation. Foreign keys protect all links.
function cms_file_record_purge_inside(PDO $db,string $workspace,array $tree): void {
    cms_file_record_transaction($db);
    foreach($tree as $id) {
        cms_query($db,'DELETE FROM core_workspace_policies WHERE workspace_id=? AND scope_id=?',[$workspace,$id]);
        cms_query($db,'DELETE FROM core_workspace_chunks WHERE workspace_id=? AND node_id=?',[$workspace,$id]);
        cms_query($db,'DELETE FROM core_workspace_versions WHERE workspace_id=? AND node_id=?',[$workspace,$id]);
        if (cms_query($db,'DELETE FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?',[$workspace,$id])->rowCount()!==1) throw new DomainException('Workspace node changed.');
    }
}
