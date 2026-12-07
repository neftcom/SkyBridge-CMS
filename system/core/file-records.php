<?php
require_once __DIR__.'/db.php';
require_once dirname(__DIR__).'/storage/file-identity.php';
require_once dirname(__DIR__).'/storage/file-stream.php';

const CMS_MEDIA_WORKSPACE='00000000000000000000000000000000';
function cms_file_record_mimes(string $workspace): array {
    return $workspace===CMS_MEDIA_WORKSPACE?['text/plain','image/jpeg','image/png','image/webp','image/gif','application/pdf','application/zip','video/mp4']:['text/plain','application/octet-stream'];
}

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
    if ($version<1||$actor<1||!in_array($mime,cms_file_record_mimes($workspace),true)) throw new InvalidArgumentException('Invalid file version.');
    $row=cms_query($db,'SELECT n.head_version,(SELECT max(v.version) FROM core_workspace_versions v WHERE v.workspace_id=n.workspace_id AND v.node_id=n.node_id) AS last_version
        FROM core_workspace_nodes n WHERE n.workspace_id=? AND n.node_id=? AND n.kind=\'file\' AND n.deleted_at IS NULL',[$workspace,$node])->fetch();
    if (!$row||($row['last_version']===null?($version!==1||(int)$row['head_version']!==1):((int)$row['head_version']!==(int)$row['last_version']||$version!==(int)$row['last_version']+1)))
        throw new DomainException('File version changed.');
}
function cms_file_record_write_inside(PDO $db,string $workspace,string $node,int $version,int $actor,$source,string $mime,int $limit): array {
    cms_file_record_version_target($db,$workspace,$node,$version,$actor,$mime);
    try {
        $prepared=$source instanceof CmsFilePreparedSource?$source:CmsFilePreparedSource::prepare($source,$limit,$mime==='text/plain');
        $prepared->requireBudget($limit);
    } catch(LengthException $e) {throw new DomainException('Workspace storage policy exceeded.',0,$e);}
    if ($mime==='text/plain'&&!$prepared->textValidated) throw new InvalidArgumentException('Text source was not validated.');
    $bytes=$prepared->bytes;$digest=$prepared->sha256;
    // A logical version always retains its quota charge. Knowledge of a
    // hash alone never grants access; only an authorized writer can bind it.
    if (cms_query($db,'INSERT INTO core_file_payloads(sha256,bytes) VALUES(?,?) ON CONFLICT(sha256) DO NOTHING',[$digest,$bytes])->rowCount()===1) {
        $q=$db->prepare('INSERT INTO core_file_payload_chunks(sha256,ordinal,data) VALUES(?,?,?)');
        $ordinal=0;
        try {
            if (!$q->bindValue(1,$digest,PDO::PARAM_STR)) throw new RuntimeException('File payload identity binding failed.');
            foreach($prepared->blocks() as $part) {
                if (!$q->bindValue(2,$ordinal++,PDO::PARAM_INT)||!$q->bindValue(3,$part,PDO::PARAM_LOB)||!$q->execute())
                    throw new RuntimeException('File payload block write failed.');
            }
        } finally {$q->closeCursor();}
    } else cms_file_record_payloads_verify($db,[$digest=>$bytes]);
    cms_query($db,'INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,?,?,?,?,?,?)',
        [$workspace,$node,$version,$mime,$bytes,$digest,$actor,time()]);
    return ['version'=>$version,'bytes'=>$bytes,'sha256'=>$digest,'mime'=>$mime];
}
function cms_file_record_current(PDO $db,string $workspace,string $node): array {
    cms_file_record_transaction($db);cms_file_id128($workspace);cms_file_id128($node);
    $row=cms_query($db,'SELECT v.* FROM core_workspace_nodes n JOIN core_workspace_versions v ON v.workspace_id=n.workspace_id AND v.node_id=n.node_id AND v.version=n.head_version
        WHERE n.workspace_id=? AND n.node_id=? AND n.kind=\'file\' AND n.deleted_at IS NULL',[$workspace,$node])->fetch();
    if (!$row) throw new DomainException('File version unavailable.');
    return $row;
}
// A caller-supplied receipt must identify an actual version, even when
// another file shares the same payload. This is not a hash-based public API.
function cms_file_record_verify(PDO $db,array $row,$sink=null): void {
    // Start from the authorized version's primary key rather than scanning
    // unrelated payloads. Both receipt fields are checked before streaming.
    $sql=cms_file_record_payload_scan_sql().' WHERE p.sha256=? AND p.bytes=? AND EXISTS(SELECT 1 FROM core_workspace_versions v WHERE v.workspace_id=? AND v.node_id=? AND v.version=? AND v.sha256=p.sha256 AND v.bytes=p.bytes) ORDER BY c.ordinal';
    $found=false;
    foreach(cms_file_record_payload_rows(cms_query($db,$sql,[$row['sha256'],(int)$row['bytes'],$row['workspace_id'],$row['node_id'],(int)$row['version']]),$sink) as $hash=>$bytes) {
        if ($found||$bytes!==(int)$row['bytes']||!hash_equals($row['sha256'],$hash)) throw new RuntimeException('Stored file receipt mismatch.');
        $found=true;
    }
    if (!$found) throw new RuntimeException('Stored file version missing.');
}
// Open an already-authorized immutable logical version. Both domains share
// the same verified, bounded-memory stream and close it on every error.
function cms_file_record_open(PDO $db,array $row): array {
    cms_file_record_transaction($db);
    $stream=cms_file_stream_temp();
    try {
        cms_file_record_verify($db,$row,$stream);
        if (!rewind($stream)) throw new RuntimeException('File stream unavailable.');
        return ['stream'=>$stream,'name'=>$row['name'],'mime'=>$row['mime'],'bytes'=>(int)$row['bytes'],
            'sha256'=>$row['sha256'],'version'=>(int)$row['version']];
    } catch(Throwable $e) {fclose($stream);throw $e;}
}
// Shared payload scan: verify each physical byte object once, including empty
// payloads. The caller must already be authorized for the logical versions.
function cms_file_record_payload_scan_sql(): string {
    return 'SELECT p.sha256,p.bytes,c.ordinal,c.data FROM core_file_payloads p LEFT JOIN core_file_payload_chunks c USING(sha256)';
}
function cms_file_record_payload_rows(iterable $rows,$sink=null): iterable {
    $hash=null;$bytes=0;$sequence=null;
    foreach($rows as $row) {
        if ($row['sha256']!==$hash) {
            if ($sequence!==null) {$sequence->finish();yield $hash=>$bytes;}
            $hash=$row['sha256'];$bytes=(int)$row['bytes'];$sequence=new CmsFileSequence($bytes,$hash);
        }
        if ($row['ordinal']!==null) $sequence->add((int)$row['ordinal'],$row['data'],$sink);
    }
    if ($sequence!==null) {$sequence->finish();yield $hash=>$bytes;}
}
function cms_file_record_payloads_verify(PDO $db,array $wanted): void {
    cms_file_record_transaction($db);
    foreach(array_chunk($wanted,400,true) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));$found=[];
        $sql=cms_file_record_payload_scan_sql()." WHERE p.sha256 IN ($in) ORDER BY p.sha256,c.ordinal";
        foreach(cms_file_record_payload_rows(cms_query($db,$sql,array_keys($batch))) as $hash=>$bytes) {
            if (!isset($batch[$hash])||$batch[$hash]!==$bytes||isset($found[$hash])) throw new RuntimeException('Stored file receipt mismatch.');
            $found[$hash]=true;
        }
        if (count($found)!==count($batch)) throw new RuntimeException('Stored file payload missing.');
    }
}
// Optional bounded native scan for archive qualification. Use the same
// ordered payload verifier; a keyset page never restarts its hash state.
function cms_file_record_payload_pages(PDO $db,int $pageRows): iterable {
    cms_file_record_transaction($db);
    if($pageRows<1) throw new InvalidArgumentException('Invalid payload page size.');
    $last=null;$base=cms_file_record_payload_scan_sql();
    do {
        $n=0;$q=cms_query($db,$base.($last===null?'':' WHERE (p.sha256,coalesce(c.ordinal,-1))>(?,?)').
            ' ORDER BY p.sha256,coalesce(c.ordinal,-1) LIMIT ?',[...($last??[]),$pageRows]);
        try {
            while(($row=$q->fetch())!==false) {
                $last=[$row['sha256'],$row['ordinal']===null?-1:(int)$row['ordinal']];
                ++$n;yield $row;
            }
        } finally {$q->closeCursor();}
    } while($n===$pageRows);
}
function cms_file_record_verify_all_payloads(PDO $db,?int $pageRows=null): void {
    if ($db->query('SELECT 1 FROM core_file_payloads p WHERE NOT EXISTS(SELECT 1 FROM core_workspace_versions v WHERE v.sha256=p.sha256) LIMIT 1')->fetchColumn()!==false)
        throw new RuntimeException('Unreferenced file payload.');
    // Do not assume foreign_key_check has already run at this call site.
    if ($db->query('SELECT 1 FROM core_workspace_versions v LEFT JOIN core_file_payloads p ON p.sha256=v.sha256 AND p.bytes=v.bytes WHERE p.sha256 IS NULL LIMIT 1')->fetchColumn()!==false)
        throw new RuntimeException('Stored file payload missing.');
    $rows=$pageRows===null?$db->query(cms_file_record_payload_scan_sql().' ORDER BY p.sha256,c.ordinal'):cms_file_record_payload_pages($db,$pageRows);
    foreach(cms_file_record_payload_rows($rows) as $verified) {}
}
// Mapping is source node => fresh destination node, supplied only by the
// authorized tree writer. Read/validate ALL budgets, targets and byte receipts
// before writing any version. No historic version or source grants are copied.
function cms_file_record_copy_many_inside(PDO $db,string $from,string $to,array $mapping,int $actor,int $remaining,int $perFile): array {
    cms_file_record_transaction($db);cms_file_id128($from);cms_file_id128($to);
    if ($actor<1) throw new InvalidArgumentException('Invalid file version.');
    if ($remaining<0||$perFile<0) throw new DomainException('Workspace storage policy exceeded.');
    $targets=[];
    foreach($mapping as $source=>$dest) {
        cms_file_id128($source);cms_file_id128($dest);
        if (isset($targets[$dest])) throw new InvalidArgumentException('Duplicate copy destination.');
        $targets[$dest]=true;
    }
    if (!$mapping) return [];
    $batches=[];$receipts=[];$payloads=[];
    // Two identities per row; the bound is a SQL batch size, not a file cap.
    foreach(array_chunk($mapping,300,true) as $batch) {
        $bind=cms_database_values(count($batch),['string','string']);$pairs=[];
        foreach($batch as $source=>$dest) {$pairs[]=$source;$pairs[]=$dest;}
        $wanted='WITH wanted(src,dst) AS (VALUES '.$bind.') ';
        $join=" FROM wanted w JOIN core_workspace_nodes s ON s.workspace_id=? AND s.node_id=w.src AND s.kind='file' AND s.deleted_at IS NULL
            JOIN core_workspace_versions v ON v.workspace_id=s.workspace_id AND v.node_id=s.node_id AND v.version=s.head_version";
        $sql=$wanted.'SELECT w.src,w.dst,v.version,v.mime,v.bytes,v.sha256'.$join.
            " JOIN core_workspace_nodes d ON d.workspace_id=? AND d.node_id=w.dst AND d.kind='file' AND d.deleted_at IS NULL AND d.head_version=1
            WHERE NOT EXISTS(SELECT 1 FROM core_workspace_versions old WHERE old.workspace_id=d.workspace_id AND old.node_id=d.node_id)";
        $found=[];
        foreach(cms_query($db,$sql,[...$pairs,$from,$to]) as $row) {
            $source=$row['src'];$bytes=(int)$row['bytes'];
            if (isset($found[$source])||$batch[$source]!==$row['dst']) throw new RuntimeException('Invalid copy projection.');
            if ($bytes<0||$bytes>$remaining||$bytes>$perFile) throw new DomainException('Workspace storage policy exceeded.');
            if (!in_array($row['mime'],['text/plain','application/octet-stream'],true)) throw new InvalidArgumentException('Invalid file version.');
            $found[$source]=true;$remaining-=$bytes;
            if (isset($payloads[$row['sha256']])&&$payloads[$row['sha256']]!==$bytes) throw new RuntimeException('Stored file receipt mismatch.');
            $payloads[$row['sha256']]=$bytes;
            $receipts[$source]=['version'=>1,'bytes'=>$bytes,'sha256'=>$row['sha256'],'mime'=>$row['mime']];
        }
        if (count($found)!==count($batch)) throw new DomainException('File version changed or unavailable.');
        $batches[]=[$batch,$wanted,$pairs,$join];
    }
    cms_file_record_payloads_verify($db,$payloads);
    $now=time();
    foreach($batches as [$batch,$wanted,$pairs,$join]) {
        $sql='INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) '.$wanted.
            'SELECT CAST(? AS TEXT),w.dst,1,v.mime,v.bytes,v.sha256,CAST(? AS BIGINT),CAST(? AS BIGINT)'.$join;
        if (cms_query($db,$sql,[...$pairs,$to,$actor,$now,$from])->rowCount()!==count($batch)) throw new DomainException('File version changed.');
        // The new authorized version references the same sealed payload.
        // No INSERT/SELECT of byte blocks, and no new physical copy.
    }
    // Caller observes the original logical copy order, not the database plan.
    $out=[];foreach($mapping as $source=>$_) $out[$source]=$receipts[$source];return $out;
}
function cms_file_record_copy_inside(PDO $db,string $from,string $source,string $to,string $node,int $actor,int $limit): array {
    return cms_file_record_copy_many_inside($db,$from,$to,[$source=>$node],$actor,$limit,$limit)[$source];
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
// Restore only a freshly inserted, uniquely staged folder. This is a
// recovery operation on a private clone, not a normal rename or trash API.
function cms_file_record_restore_folder_inside(PDO $db,array $row,string $stagingName): void {
    cms_file_record_transaction($db);
    if (($row['workspace_id']??null)!==CMS_MEDIA_WORKSPACE||($row['kind']??null)!=='folder'||!is_int($row['deleted_at']??null)||
        !preg_match('/^restore-[a-f0-9]{32}$/D',$stagingName)||!cms_file_name_valid($row['name'])) throw new InvalidArgumentException('Invalid archived folder receipt.');
    if (cms_query($db,'UPDATE core_workspace_nodes SET name=?,deleted_at=? WHERE workspace_id=? AND node_id=? AND kind=\'folder\' AND name=? AND deleted_at IS NULL AND revision=?',
        [$row['name'],$row['deleted_at'],CMS_MEDIA_WORKSPACE,$row['node_id'],$stagingName,$row['revision']])->rowCount()!==1)
        throw new RuntimeException('Archived folder staging changed.');
}
// Caller authorizes an exact descendants-first subtree. Validate the entire
// selection and its immediate child closure before any write. Delete versions
// set-wise; last-reference cleanup releases payloads. Delete leaf layers to preserve immediate RESTRICT
// parent FKs; no disabled constraints or dependence on SQL row order.
function cms_file_record_purge_inside(PDO $db,string $workspace,array $tree): void {
    cms_file_record_transaction($db);cms_file_id128($workspace);
    if (!array_is_list($tree)) throw new InvalidArgumentException('Invalid file deletion plan.');
    $wanted=[];
    foreach($tree as $id) {
        cms_file_id128($id);
        if (isset($wanted[$id])) throw new InvalidArgumentException('Repeated file deletion identity.');
        $wanted[$id]=true;
    }
    if (!$tree) return;
    $parents=[];
    foreach(array_chunk($tree,300) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        // UNION ALL keeps both indexed lookup paths; duplicate projection
        // rows are harmless and are collapsed by identity below.
        $sql="SELECT node_id,parent_id FROM core_workspace_nodes WHERE workspace_id=? AND node_id IN ($in)
            UNION ALL SELECT node_id,parent_id FROM core_workspace_nodes WHERE workspace_id=? AND parent_id IN ($in)";
        foreach(cms_query($db,$sql,[$workspace,...$batch,$workspace,...$batch]) as $row) {
            if (!isset($wanted[$row['node_id']])) throw new DomainException('Incomplete file deletion plan.');
            $parents[$row['node_id']]=$row['parent_id'];
        }
    }
    if (count($parents)!==count($tree)) throw new DomainException('Workspace node changed.');
    $height=[];$seen=[];$layers=[];
    foreach($tree as $id) {
        $h=$height[$id]??0;$parent=$parents[$id];$seen[$id]=true;
        if ($parent!==null&&isset($wanted[$parent])) {
            if (isset($seen[$parent])) throw new DomainException('File deletion plan must be descendants first.');
            $height[$parent]=max($height[$parent]??0,$h+1);
        }
        $layers[$h][]=$id;
    }
    foreach(array_chunk($tree,400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));$args=[$workspace,...$batch];
        cms_query($db,"DELETE FROM core_workspace_policies WHERE workspace_id=? AND scope_id IN ($in)",$args);
        cms_query($db,"DELETE FROM core_workspace_versions WHERE workspace_id=? AND node_id IN ($in)",$args);
    }
    ksort($layers,SORT_NUMERIC);
    foreach($layers as $ids) foreach(array_chunk($ids,400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        if (cms_query($db,"DELETE FROM core_workspace_nodes WHERE workspace_id=? AND node_id IN ($in)",[$workspace,...$batch])->rowCount()!==count($batch))
            throw new DomainException('Workspace node changed.');
    }
}
