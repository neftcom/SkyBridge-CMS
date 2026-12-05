<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require_once $root.'/system/core/file-records.php';
require_once $root.'/system/core/workspace-storage.php';
require_once $root.'/system/core/workspace-tree.php';
trait FileRecordBatchCounter {
    public int $reads=0,$writes=0;
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$sql)) ++$this->reads;
        elseif (preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i',$sql)) ++$this->writes;
        return parent::prepare($sql,$options);
    }
    public function resetCounts(): void {$this->reads=$this->writes=0;}
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';class FileRecordBatchPDO extends CmsFixturePDO {use FileRecordBatchCounter;}$db=new FileRecordBatchPDO();
} else {
    class FileRecordBatchPDO extends PDO {use FileRecordBatchCounter;}
    $db=new FileRecordBatchPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$n=0;
function fb_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function fb_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException|LogicException $e){fb_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
function fb_folder(PDO $db,string $workspace,string $name): string {
    $id=cms_file_record_insert_inside($db,$workspace,'',$name,'folder');
    cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$workspace,$id]);return $id;
}
function fb_write(PDO $db,string $w,string $id,int $version,string $bytes): array {
    $s=cms_file_stream_temp();try {cms_file_stream_write($s,$bytes);rewind($s);return cms_file_record_write_inside($db,$w,$id,$version,1,$s,'application/octet-stream',strlen($bytes));}
    finally {fclose($s);}
}
// Test-only original scalar copy: same five SQL operations per file as the
// previous production writer. Shared single-version verification is one read.
function fb_old_copy(PDO $db,string $from,string $source,string $to,string $dest,int $actor,int $limit): array {
    $row=cms_file_record_current($db,$from,$source);$bytes=(int)$row['bytes'];
    if ($limit<0||$bytes>$limit) throw new DomainException('Budget');
    cms_file_record_version_target($db,$to,$dest,1,$actor,$row['mime']);cms_file_record_verify($db,$row);
    cms_query($db,'INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,1,?,?,?,?,?)',[$to,$dest,$row['mime'],$bytes,$row['sha256'],$actor,time()]);
    cms_query($db,'INSERT INTO core_workspace_chunks(workspace_id,node_id,version,ordinal,data) SELECT ?,?,1,ordinal,data FROM core_workspace_chunks WHERE workspace_id=? AND node_id=? AND version=?',[$to,$dest,$from,$source,(int)$row['version']]);
    return ['version'=>1,'bytes'=>$bytes,'sha256'=>$row['sha256'],'mime'=>$row['mime']];
}
function fb_old_purge(PDO $db,string $w,array $tree): void {
    foreach($tree as $id) {
        cms_query($db,'DELETE FROM core_workspace_policies WHERE workspace_id=? AND scope_id=?',[$w,$id]);
        cms_query($db,'DELETE FROM core_workspace_chunks WHERE workspace_id=? AND node_id=?',[$w,$id]);
        cms_query($db,'DELETE FROM core_workspace_versions WHERE workspace_id=? AND node_id=?',[$w,$id]);
        if (cms_query($db,'DELETE FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?',[$w,$id])->rowCount()!==1) throw new LogicException('Missing deletion target');
    }
}
$a=str_repeat('a',32);$b=str_repeat('b',32);
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,?,1),(?,?,1)',[$a,1,$b,2]);
$measures=[];$purges=[];
cms_transaction($db,function(PDO $db) use($a,$b,&$measures,&$purges): void {
    $src=fb_folder($db,$a,'source');$sources=[];$expected=[];$total=0;
    for($i=1;$i<=401;$i++) {
        $id=cms_file_record_insert_inside($db,$a,$src,'file-'.$i,'file');$sources[]=$id;
        $bytes=$i===1?'old':($i===2?'':($i===3?str_repeat('x',CMS_FILE_BLOCK_BYTES).'tail':"file-$i\0"));
        $expected[$id]=fb_write($db,$a,$id,1,$bytes);
        if ($i===1) {$expected[$id]=fb_write($db,$a,$id,2,'current');cms_file_record_advance_inside($db,$a,$id,1,2);}
        $expected[$id]['version']=1;$total+=$expected[$id]['bytes'];
    }
    $unrelated=fb_folder($db,$b,'untouched');
    foreach([1,20,100,401] as $count) {
        $oldRoot=fb_folder($db,$b,'old-'.$count);$newRoot=fb_folder($db,$b,'new-'.$count);$old=[];$new=[];$size=0;
        foreach(array_slice($sources,0,$count) as $i=>$id) {
            $old[$id]=cms_file_record_insert_inside($db,$b,$oldRoot,'file-'.$i,'file');
            $new[$id]=cms_file_record_insert_inside($db,$b,$newRoot,'file-'.$i,'file');$size+=$expected[$id]['bytes'];
        }
        $db->resetCounts();$oldReceipts=[];
        foreach($old as $id=>$dest) $oldReceipts[$id]=fb_old_copy($db,$a,$id,$b,$dest,2,$size);
        $before=$db->reads+$db->writes;fb_check($db->reads===3*$count&&$db->writes===2*$count,'old copy SQL count');
        $db->resetCounts();$newReceipts=cms_file_record_copy_many_inside($db,$a,$b,$new,2,$size,$size);
        $after=$db->reads+$db->writes;fb_check($newReceipts===$oldReceipts&&$newReceipts===array_intersect_key($expected,$new),'exact copy receipts and order');
        fb_check($db->reads===2*(int)ceil($count/300)&&$db->writes===2*(int)ceil($count/300),'batch copy SQL count');
        $measures[]="$count:$before->$after";
        foreach($new as $id=>$dest) {
            $row=cms_file_record_current($db,$b,$dest);$receipt=$expected[$id];
            if ((int)$row['version']!==1||(int)$row['actor_id']!==2||(int)$row['bytes']!==$receipt['bytes']||$row['sha256']!==$receipt['sha256']) throw new LogicException('Copied version metadata');
            cms_file_record_verify($db,$row);
        }
        fb_check(true,'all new byte receipts verified');
        $oldTree=[...array_values($old),$oldRoot];$newTree=[...array_values($new),$newRoot];
        cms_file_record_trash_inside($db,$b,$oldRoot,1,false);cms_file_record_trash_inside($db,$b,$newRoot,1,false);
        $db->resetCounts();fb_old_purge($db,$b,$oldTree);$before=$db->writes+$db->reads;
        fb_check($before===4*($count+1),'old purge SQL count');
        $db->resetCounts();cms_file_record_purge_inside($db,$b,$newTree);$after=$db->reads+$db->writes;
        fb_check($db->reads===(int)ceil(($count+1)/300)&&$db->writes===3*(int)ceil(($count+1)/400)+(int)ceil($count/400)+1,'batch purge SQL count');
        $purges[]=($count+1).":$before->$after";
        fb_check(cms_query($db,'SELECT 1 FROM core_workspace_nodes WHERE workspace_id=? AND (node_id=? OR parent_id=?)',[$b,$newRoot,$newRoot])->fetchColumn()===false,'purged tree');
    }
    fb_check(cms_file_record_current($db,$a,$sources[0])['version']===2,'current source retained');
    fb_check((int)cms_query($db,'SELECT count(*) FROM core_workspace_versions WHERE workspace_id=? AND node_id=?',[$a,$sources[0]])->fetchColumn()===2,'history retained');
    fb_check(cms_query($db,'SELECT 1 FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?',[$b,$unrelated])->fetchColumn()!==false,'other tree retained');
    $dest=fb_folder($db,$b,'validation');$map=[];
    foreach($sources as $i=>$id) $map[$id]=cms_file_record_insert_inside($db,$b,$dest,'f-'.$i,'file');
    $db->resetCounts();fb_reject(fn()=>cms_file_record_copy_many_inside($db,$a,$b,$map,2,$total-1,PHP_INT_MAX));
    fb_check($db->writes===0,'global quota failure before any version write');
    $db->resetCounts();fb_reject(fn()=>cms_file_record_copy_many_inside($db,$a,$b,$map,2,$total,10));fb_check($db->writes===0,'per-file limit before writes');
    $invalid=$map;$invalid[$sources[400]]=str_repeat('f',32);$db->resetCounts();
    fb_reject(fn()=>cms_file_record_copy_many_inside($db,$a,$b,$invalid,2,$total,PHP_INT_MAX));fb_check($db->writes===0,'missing target in second batch rejected before writes');
    $duplicate=$map;$duplicate[$sources[400]]=$map[$sources[0]];fb_reject(fn()=>cms_file_record_copy_many_inside($db,$a,$b,$duplicate,2,$total,PHP_INT_MAX));
    // Corrupt a source by adding a false receipt in the last batch. Neither
    // earlier batch nor this one may write a version before verification.
    $bad=cms_file_record_insert_inside($db,$a,$src,'corrupt','file');
    cms_query($db,"INSERT INTO core_workspace_versions(workspace_id,node_id,version,mime,bytes,sha256,actor_id,created_at) VALUES(?,?,1,'text/plain',0,?,1,1)",[$a,$bad,str_repeat('0',64)]);
    $badTarget=cms_file_record_insert_inside($db,$b,$dest,'bad','file');$badMap=$map+[$bad=>$badTarget];
    $db->resetCounts();fb_reject(fn()=>cms_file_record_copy_many_inside($db,$a,$b,$badMap,2,$total,PHP_INT_MAX));fb_check($db->writes===0,'corrupt late receipt blocks all version writes');
    fb_reject(fn()=>cms_workspace_verify_storage($db));cms_file_record_purge_inside($db,$a,[$bad]);
    // A caller-supplied receipt must identify an existing version even when empty.
    fb_reject(fn()=>cms_file_record_verify($db,['workspace_id'=>$a,'node_id'=>str_repeat('f',32),'version'=>1,'bytes'=>0,'sha256'=>hash('sha256','')]));
    $newSame=cms_file_record_insert_inside($db,$a,$src,'same-space','file');
    fb_check(cms_file_record_copy_inside($db,$a,$sources[0],$a,$newSame,1,7)===$expected[$sources[0]],'same namespace adapter');
    fb_check(cms_file_record_current($db,$a,$newSame)['sha256']===$expected[$sources[0]]['sha256'],'same namespace content');
    // Complete subtree preflight before writing. Destination nodes have no
    // versions after rejected copy; finish them before commit by purging.
    $tree=[...array_values($map),$badTarget,$dest];
    foreach([[$dest],[$dest,...array_values($map),$badTarget],[$tree[0],$tree[0]],[$tree[0],str_repeat('f',32)]] as $wrong) {
        $db->resetCounts();fb_reject(fn()=>cms_file_record_purge_inside($db,$b,$wrong));fb_check($db->writes===0,'malformed purge rejected before writes');
    }
    cms_file_record_purge_inside($db,$b,$tree);
    $deep=fb_folder($db,$b,'deep');$chain=[$deep];$parent=$deep;
    for($i=0;$i<12;$i++) {$parent=cms_file_record_insert_inside($db,$b,$parent,'nested','folder');$chain[]=$parent;}
    cms_file_record_purge_inside($db,$b,array_reverse($chain));
    fb_check(cms_query($db,'SELECT 1 FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?',[$b,$deep])->fetchColumn()===false,'deep chain respects immediate parent FK');
    cms_workspace_verify_storage($db);fb_check(true,'common complete storage scan');
    fb_check($db->inTransaction(),'outer transaction retained');
});
fb_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' file record batch, verification and lifecycle checks; copy SQL '.implode(', ',$measures).'; purge SQL '.implode(', ',$purges).".\n";
