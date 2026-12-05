<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require_once $root.'/system/core/file-records.php';
require_once $root.'/system/core/workspace-storage.php';
require_once $root.'/system/core/file-policy.php';
trait PayloadCounter {
    public int $reads=0,$writes=0;
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$sql)) ++$this->reads;
        elseif (preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i',$sql)) ++$this->writes;
        return parent::prepare($sql,$options);
    }
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';class PayloadPDO extends CmsFixturePDO {use PayloadCounter;}$db=new PayloadPDO();
} else {
    class PayloadPDO extends PDO {use PayloadCounter;}
    $db=new PayloadPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
}
$n=0;
function pu_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function pu_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException|LogicException $e){pu_check(true,'rejected');return;}throw new LogicException('Expected rejection');}
function pu_count(PDO $db,string $sql,array $args=[]): int {return (int)cms_query($db,$sql,$args)->fetchColumn();}
function pu_write(PDO $db,string $w,string $id,int $v,int $actor,string $bytes,string $mime='application/octet-stream',?int $limit=null): array {
    $s=cms_file_stream_temp();try {cms_file_stream_write($s,$bytes);rewind($s);return cms_file_record_write_inside($db,$w,$id,$v,$actor,$s,$mime,$limit??strlen($bytes));}
    finally {fclose($s);}
}
function pu_root(PDO $db,string $w,string $name,string $kind='folder'): string {
    $id=cms_file_record_insert_inside($db,$w,'',$name,$kind);cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$w,$id]);return $id;
}
$a=str_repeat('a',32);$b=str_repeat('b',32);
foreach([1,2] as $i) cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture']);
cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,?,1),(?,?,1)',[$a,1,$b,2]);
$body=str_repeat('x',CMS_FILE_BLOCK_BYTES*2).'end';$size=strlen($body);$digest=hash('sha256',$body);
$metrics=[];
cms_transaction($db,function(PDO $db) use($a,$b,$body,$size,$digest,&$metrics): void {
    $src=pu_root($db,$a,'source','file');$first=pu_write($db,$a,$src,1,1,$body);
    pu_check($first['sha256']===$digest&&$first['bytes']===$size,'first payload receipt');
    pu_check(pu_count($db,'SELECT count(*) FROM core_file_payloads')===1,'one payload');
    pu_check(pu_count($db,'SELECT count(*) FROM core_file_payload_chunks')===3,'physical blocks');
    $dup=pu_root($db,$b,'duplicate','file');$second=pu_write($db,$b,$dup,1,2,$body,'text/plain');
    pu_check($second['mime']==='text/plain'&&$second['sha256']===$digest,'mime independent from bytes');
    pu_check(pu_count($db,'SELECT count(*) FROM core_file_payload_chunks')===3,'duplicate upload does not duplicate chunks');
    pu_check(pu_count($db,'SELECT count(*) FROM core_workspace_versions')===2,'two independent identities');
    pu_write($db,$a,$src,2,1,$body);cms_file_record_advance_inside($db,$a,$src,1,2);
    pu_check(pu_count($db,'SELECT count(*) FROM core_workspace_versions')===3,'history remains independent');
    pu_check(cms_file_account_usage($db,1)===$size*2&&cms_file_account_usage($db,2)===$size,'logical quota counts every retained version');
    $new=pu_root($db,$a,'new','file');pu_reject(fn()=>pu_write($db,$a,$new,1,1,$body,'text/plain',$size-1));
    pu_check(pu_count($db,'SELECT count(*) FROM core_workspace_versions WHERE node_id=?',[$new])===0,'known hash does not bypass quota');
    cms_file_record_copy_inside($db,$b,$dup,$a,$new,1,$size);
    $copyRoot=pu_root($db,$b,'copies');$map=[];
    // Same physical payload, independent current versions in different nodes.
    for($i=0;$i<401;++$i) {
        $source=cms_file_record_insert_inside($db,$a,'','source-'.$i,'file');
        cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$a,$source]);
        cms_file_record_copy_inside($db,$a,$src,$a,$source,1,$size);
        $map[$source]=cms_file_record_insert_inside($db,$b,$copyRoot,'copy-'.$i,'file');
    }
    $db->reads=$db->writes=0;
    $receipts=cms_file_record_copy_many_inside($db,$a,$b,$map,2,$size*401,$size);
    $metrics=[$db->reads,$db->writes];
    pu_check(count($receipts)===401&&$metrics===[3,2],'401 copies, two mapping batches and one unique payload verification');
    pu_check(pu_count($db,'SELECT count(*) FROM core_file_payloads')===1&&pu_count($db,'SELECT sum(length(data)) FROM core_file_payload_chunks')===$size,'all copies physically share bytes');
    pu_check(pu_count($db,'SELECT sum(bytes) FROM core_workspace_versions')===$size*806,'all logical versions count');
    pu_check(cms_file_account_usage($db,1)===$size*404&&cms_file_account_usage($db,2)===$size*402,'logical quotas include copies');
    $v=cms_file_record_current($db,$b,$dup);$out=cms_file_stream_temp();
    try {cms_file_record_verify($db,$v,$out);rewind($out);pu_check(stream_get_contents($out)===$body,'read authorized version');}finally{fclose($out);}
    pu_reject(fn()=>cms_file_record_verify($db,array_replace($v,['node_id'=>str_repeat('f',32)])));
    pu_reject(fn()=>cms_file_record_verify($db,array_replace($v,['bytes'=>$size-1])));
    pu_reject(fn()=>cms_query($db,'DELETE FROM core_file_payloads WHERE sha256=?',[$digest]));
    pu_reject(fn()=>cms_query($db,'UPDATE core_file_payload_chunks SET data=? WHERE sha256=? AND ordinal=0',['bad',$digest]));
    pu_reject(fn()=>cms_query($db,'DELETE FROM core_file_payload_chunks WHERE sha256=? AND ordinal=0',[$digest]));
    pu_reject(fn()=>cms_query($db,"INSERT INTO core_file_payload_chunks VALUES(?,3,X'01')",[$digest]));
    pu_reject(fn()=>cms_query($db,'UPDATE core_file_payloads SET bytes=0 WHERE sha256=?',[$digest]));
    cms_workspace_verify_storage($db);pu_check(true,'verify unique payloads including history');
    // Release every copy and source except the last reference in another owner.
    cms_file_record_purge_inside($db,$a,[$src,$new,...array_keys($map)]);
    pu_check(pu_count($db,'SELECT count(*) FROM core_file_payloads')===1,'other owner still holds payload');
    cms_file_record_purge_inside($db,$b,[...array_values($map),$copyRoot]);
    pu_check(pu_count($db,'SELECT count(*) FROM core_workspace_versions')===1,'last reference retained');
    cms_file_record_purge_inside($db,$b,[$dup]);
    pu_check(pu_count($db,'SELECT count(*) FROM core_file_payloads')===0&&pu_count($db,'SELECT count(*) FROM core_file_payload_chunks')===0,'last reference releases bytes');
    $empty=pu_root($db,$a,'empty','file');pu_write($db,$a,$empty,1,1,'');
    $empty2=pu_root($db,$b,'empty','file');pu_write($db,$b,$empty2,1,2,'');
    pu_check(pu_count($db,'SELECT count(*) FROM core_file_payloads')===1&&pu_count($db,'SELECT count(*) FROM core_file_payload_chunks')===0,'empty payload shared without blocks');
    cms_workspace_verify_storage($db);pu_check(true,'empty payload verification');
    cms_file_record_purge_inside($db,$a,[$empty]);pu_check(pu_count($db,'SELECT count(*) FROM core_file_payloads')===1,'empty payload retained');
    cms_file_record_purge_inside($db,$b,[$empty2]);pu_check(pu_count($db,'SELECT count(*) FROM core_file_payloads')===0,'empty payload released');
});
pu_reject(fn()=>cms_transaction($db,function(PDO $db) use($a,$body): void {$id=pu_root($db,$a,'rollback','file');pu_write($db,$a,$id,1,1,$body);throw new DomainException('rollback');}));
pu_check(pu_count($db,'SELECT count(*) FROM core_file_payloads')===0&&pu_count($db,'SELECT count(*) FROM core_workspace_versions')===0,'rollback no orphan payload');
cms_transaction($db,function(PDO $db) use($a,$digest,$size,$body): void {
    cms_query($db,'INSERT INTO core_file_payloads VALUES(?,?)',[$digest,$size]);
    pu_reject(fn()=>cms_workspace_verify_storage($db));
    // A corrupted existing hash must not be used by a fresh upload.
    $bad=pu_root($db,$a,'bad','file');pu_reject(fn()=>pu_write($db,$a,$bad,1,1,$body));
    cms_file_record_purge_inside($db,$a,[$bad]);cms_query($db,'DELETE FROM core_file_payloads WHERE sha256=?',[$digest]);
});
pu_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
pu_check($db->query('PRAGMA integrity_check')->fetchColumn()==='ok','integrity');
echo 'PASS: '.$n.' shared payload, logical quota, rollback, integrity and last-reference checks; 401 copies: '.$metrics[0].' SELECT, '.$metrics[1].' writes; '.($size*806).' logical bytes, '.$size." physical bytes.\n";
