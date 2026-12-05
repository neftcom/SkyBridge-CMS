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
// One ordered verifier for delivery, current-version copy and complete backup
// scans. Each input must be ordered by (workspace_id,node_id,version,ordinal).
// LEFT JOIN retains empty versions; no file is published by this reader.
function cms_file_record_verified_rows(iterable $rows,$sink=null): iterable {
    $current=null;$meta=null;$sequence=null;
    foreach($rows as $row) {
        $key=[$row['workspace_id'],$row['node_id'],(int)$row['version']];
        if ($key!==$current) {
            if ($sequence!==null) {$sequence->finish();yield $meta;}
            $current=$key;$meta=['workspace_id'=>$key[0],'node_id'=>$key[1],'version'=>$key[2],
                'bytes'=>(int)$row['bytes'],'sha256'=>$row['sha256']];
            $sequence=new CmsFileSequence($meta['bytes'],$meta['sha256']);
        }
        if ($row['ordinal']!==null) $sequence->add((int)$row['ordinal'],$row['data'],$sink);
    }
    if ($sequence!==null) {$sequence->finish();yield $meta;}
}
function cms_file_record_version_scan_sql(bool $currentOnly=false): string {
    return 'SELECT v.workspace_id,v.node_id,v.version,v.bytes,v.sha256,c.ordinal,c.data
        FROM core_workspace_versions v'.($currentOnly?' CROSS JOIN core_workspace_nodes n ON n.workspace_id=v.workspace_id AND n.node_id=v.node_id AND n.head_version=v.version':'').'
        LEFT JOIN core_workspace_chunks c USING(workspace_id,node_id,version)';
}
function cms_file_record_verify(PDO $db,array $row,$sink=null): void {
    $q=cms_query($db,cms_file_record_version_scan_sql().' WHERE v.workspace_id=? AND v.node_id=? AND v.version=? ORDER BY c.ordinal',
        [$row['workspace_id'],$row['node_id'],(int)$row['version']]);
    $found=false;
    foreach(cms_file_record_verified_rows($q,$sink) as $meta) {
        if ($found||$meta['bytes']!==(int)$row['bytes']||!hash_equals($row['sha256'],$meta['sha256']))
            throw new RuntimeException('Stored file receipt mismatch.');
        $found=true;
    }
    if (!$found) throw new RuntimeException('Stored file version missing.');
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
    $batches=[];$receipts=[];$versions=[];
    // Two identities per row; the bound is a SQL batch size, not a file cap.
    foreach(array_chunk($mapping,300,true) as $batch) {
        $bind=implode(',',array_fill(0,count($batch),'(?,?)'));$pairs=[];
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
            $found[$source]=true;$remaining-=$bytes;$versions[$source]=(int)$row['version'];
            $receipts[$source]=['version'=>1,'bytes'=>$bytes,'sha256'=>$row['sha256'],'mime'=>$row['mime']];
        }
        if (count($found)!==count($batch)) throw new DomainException('File version changed or unavailable.');
        $batches[]=[$batch,$wanted,$pairs,$join];
    }
    foreach($batches as [$batch]) {
        $in=implode(',',array_fill(0,count($batch),'?'));$found=[];
        $sql=cms_file_record_version_scan_sql(true)." WHERE v.workspace_id=? AND v.node_id IN ($in) ORDER BY v.workspace_id,v.node_id,v.version,c.ordinal";
        foreach(cms_file_record_verified_rows(cms_query($db,$sql,[$from,...array_keys($batch)])) as $meta) {
            $source=$meta['node_id'];$receipt=$receipts[$source]??null;
            if ($receipt===null||isset($found[$source])||$versions[$source]!==$meta['version']||$receipt['bytes']!==$meta['bytes']||!hash_equals($receipt['sha256'],$meta['sha256']))
                throw new RuntimeException('Stored file receipt mismatch.');
            $found[$source]=true;
        }
        if (count($found)!==count($batch)) throw new RuntimeException('Stored file version missing.');
    }
    $now=time();
    foreach($batches as [$batch,$wanted,$pairs,$join]) {
        $sql='INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) '.$wanted.
            'SELECT ?,w.dst,1,v.mime,v.bytes,v.sha256,?,?'.$join;
        if (cms_query($db,$sql,[...$pairs,$to,$actor,$now,$from])->rowCount()!==count($batch)) throw new DomainException('File version changed.');
        $sql='INSERT INTO core_workspace_chunks(workspace_id,node_id,version,ordinal,data) '.$wanted.
            'SELECT ?,w.dst,1,c.ordinal,c.data'.$join.' JOIN core_workspace_chunks c ON c.workspace_id=v.workspace_id AND c.node_id=v.node_id AND c.version=v.version';
        cms_query($db,$sql,[...$pairs,$to,$from]);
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
// Caller authorizes an exact descendants-first subtree. Validate the entire
// selection and its immediate child closure before any write. Delete versions
// and bytes set-wise, then delete leaf layers to preserve immediate RESTRICT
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
        cms_query($db,"DELETE FROM core_workspace_chunks WHERE workspace_id=? AND node_id IN ($in)",$args);
        cms_query($db,"DELETE FROM core_workspace_versions WHERE workspace_id=? AND node_id IN ($in)",$args);
    }
    ksort($layers,SORT_NUMERIC);
    foreach($layers as $ids) foreach(array_chunk($ids,400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        if (cms_query($db,"DELETE FROM core_workspace_nodes WHERE workspace_id=? AND node_id IN ($in)",[$workspace,...$batch])->rowCount()!==count($batch))
            throw new DomainException('Workspace node changed.');
    }
}
