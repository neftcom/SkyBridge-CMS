<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/access.php';
require_once __DIR__.'/file-policy.php';

// Storage is in the private SQLite snapshot. Internal chunking bounds the
// memory used by a streamed file, not its logical size or number of versions.
const CMS_WORKSPACE_CHUNK=262144;
function cms_workspace_storage_budget(PDO $db,int $actor,int $owner): int {
    if (!$db->inTransaction()) throw new LogicException('Workspace transaction required.');
    $policy=cms_file_policy(sps_storage_json_read(sps_data_path('config/file-policy.json'),[],$db));
    if (!$policy['uploads_enabled']||!cms_access_allowed($db,$actor,'files.upload')||
        !cms_access_allowed($db,$actor,'files.private')) throw new DomainException('Workspace content write denied.');
    $quota=cms_access_quota($db,$owner);$used=cms_file_account_usage($db,$owner);
    if ($quota===0||$used>$quota) throw new DomainException('Workspace storage quota unavailable.');
    return min($quota-$used,$policy['max_file_bytes']);
}
function cms_workspace_write_version_inside(PDO $db,string $workspace,string $node,int $version,int $actor,int $owner,$source,string $mime): array {
    if (!$db->inTransaction()||!is_resource($source)||get_resource_type($source)!=='stream'||
        !in_array($mime,['text/plain','application/octet-stream'],true)) throw new InvalidArgumentException('Invalid file stream.');
    $limit=cms_workspace_storage_budget($db,$actor,$owner);
    $stage=fopen('php://temp/maxmemory:1048576','w+b');
    if (!$stage) throw new RuntimeException('Temporary file stream unavailable.');
    try {
        $hash=hash_init('sha256');$bytes=0;
        while (!feof($source)) {
            $part=fread($source,CMS_WORKSPACE_CHUNK);
            if ($part===false||($part===''&&!feof($source))) throw new RuntimeException('Could not read file stream.');
            $size=strlen($part);if ($size===0) break;
            if ($size>$limit-$bytes) throw new DomainException('Workspace storage policy exceeded.');
            if (fwrite($stage,$part)!==$size) throw new RuntimeException('Could not stage file.');
            $bytes+=$size;hash_update($hash,$part);
        }
        $digest=hash_final($hash);
        if (!rewind($stage)) throw new RuntimeException('Could not rewind file.');
        cms_query($db,'INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,?,?,?,?,?,?)',
            [$workspace,$node,$version,$mime,$bytes,$digest,$actor,time()]);
        $q=$db->prepare('INSERT INTO core_workspace_chunks(workspace_id,node_id,version,ordinal,data) VALUES(?,?,?,?,?)');
        $q->bindValue(1,$workspace,PDO::PARAM_STR);$q->bindValue(2,$node,PDO::PARAM_STR);$q->bindValue(3,$version,PDO::PARAM_INT);
        $ordinal=0;
        while (!feof($stage)) {
            $part=fread($stage,CMS_WORKSPACE_CHUNK);
            if ($part===false||($part===''&&!feof($stage))) throw new RuntimeException('Staged content unreadable.');
            if ($part==='') break;
            $q->bindValue(4,$ordinal++,PDO::PARAM_INT);$q->bindValue(5,$part,PDO::PARAM_LOB);$q->execute();
        }
        return ['version'=>$version,'bytes'=>$bytes,'sha256'=>$digest,'mime'=>$mime];
    } finally {fclose($stage);}
}
function cms_workspace_chunk_data($data): string {
    if (is_resource($data)) $data=stream_get_contents($data);
    if (!is_string($data)||$data===''||strlen($data)>CMS_WORKSPACE_CHUNK) throw new RuntimeException('Invalid stored file chunk.');
    return $data;
}
// Reuse the same verification on delivery and full backup. A corrupt file is
// never returned partially: the verified stream is private until this returns.
function cms_workspace_version_verify(PDO $db,array $row,$sink=null): void {
    $q=cms_query($db,'SELECT ordinal,data FROM core_workspace_chunks WHERE workspace_id=? AND node_id=? AND version=? ORDER BY ordinal',
        [$row['workspace_id'],$row['node_id'],(int)$row['version']]);
    $hash=hash_init('sha256');$bytes=0;$ordinal=0;$expected=(int)$row['bytes'];
    foreach($q as $chunk) {
        $part=cms_workspace_chunk_data($chunk['data']);$size=strlen($part);
        if ((int)$chunk['ordinal']!==$ordinal++||$size>$expected-$bytes) throw new RuntimeException('File chunk sequence mismatch.');
        $bytes+=$size;hash_update($hash,$part);
        if ($sink!==null&&fwrite($sink,$part)!==$size) throw new RuntimeException('File stream write failed.');
    }
    if ($bytes!==$expected||!hash_equals($row['sha256'],hash_final($hash))) throw new RuntimeException('Stored file integrity mismatch.');
}
function cms_workspace_verify_storage(PDO $db): void {
    if ($db->query('SELECT 1 FROM core_workspace_nodes n LEFT JOIN core_workspace_policies p ON p.workspace_id=n.workspace_id AND p.scope_id=n.node_id WHERE n.parent_id IS NULL AND p.scope_id IS NULL LIMIT 1')->fetchColumn()!==false)
        throw new RuntimeException('Workspace root policy missing.');
    // One ordered scan verifies all file versions, including archived and
    // deleted objects. No file data is emitted or copied to public storage.
    $sql='SELECT v.workspace_id,v.node_id,v.version,v.bytes,v.sha256,c.ordinal,c.data
        FROM core_workspace_versions v LEFT JOIN core_workspace_chunks c USING(workspace_id,node_id,version)
        ORDER BY v.workspace_id,v.node_id,v.version,c.ordinal';
    $current=null;$hash=null;$bytes=0;$ordinal=0;$expected=0;$digest='';
    $finish=static function() use(&$current,&$hash,&$bytes,&$expected,&$digest): void {
        if ($current!==null&&($bytes!==$expected||!hash_equals($digest,hash_final($hash))))
            throw new RuntimeException('Workspace backup content mismatch.');
    };
    foreach($db->query($sql) as $row) {
        $key=[$row['workspace_id'],$row['node_id'],(int)$row['version']];
        if ($key!==$current) {
            $finish();$current=$key;$hash=hash_init('sha256');$bytes=0;$ordinal=0;$expected=(int)$row['bytes'];$digest=$row['sha256'];
        }
        if ($row['ordinal']===null) continue;
        $part=cms_workspace_chunk_data($row['data']);$size=strlen($part);
        if ((int)$row['ordinal']!==$ordinal++||$size>$expected-$bytes) throw new RuntimeException('Workspace backup chunk sequence mismatch.');
        $bytes+=$size;hash_update($hash,$part);
    }
    $finish();
}
