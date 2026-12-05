<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require_once $root.'/system/core/file-records.php';
require_once $root.'/system/core/workspace-tree.php';
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');$db->exec(file_get_contents(__DIR__.'/file-records.sql'));$db->exec(file_get_contents($root.'/system/core/workspaces.sql'));}
$n=0;
function fr_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function fr_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException|LogicException $e){fr_check(true,'rejected');return;}throw new LogicException('Invalid file record operation accepted.');}
function fr_stream(string $bytes) {$s=cms_file_stream_temp();cms_file_stream_write($s,$bytes);rewind($s);return $s;}
function fr_write(PDO $db,string $w,string $n,int $v,string $bytes,int $limit): array {$s=fr_stream($bytes);try {return cms_file_record_write_inside($db,$w,$n,$v,1,$s,'application/octet-stream',$limit);}finally {fclose($s);}}
function fr_policy(PDO $db,string $w,string $n): void {cms_query($db,'INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',[$w,$n]);}
function fr_node(PDO $db,string $w,string $n): array|false {return cms_query($db,'SELECT * FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?',[$w,$n])->fetch();}
$a=str_repeat('a',32);$b=str_repeat('b',32);
cms_query($db,'INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,?,1),(?,?,1)',[$a,1,$b,2]);
fr_reject(fn()=>cms_file_record_insert_inside($db,$a,'','outside','folder'));
$body=str_repeat('abc',CMS_FILE_BLOCK_BYTES).'tail';
$ids=cms_transaction($db,function(PDO $db)use($a,$b,$body) {
    $folder=cms_file_record_insert_inside($db,$a,'','src','folder');fr_policy($db,$a,$folder);
    $file=cms_file_record_insert_inside($db,$a,$folder,'main.bin','file');
    fr_reject(fn()=>fr_write($db,$a,$file,2,'x',9));
    $v=fr_write($db,$a,$file,1,$body,strlen($body));
    fr_check($v['bytes']===strlen($body)&&$v['sha256']===hash('sha256',$body),'first persistent version');
    fr_check(cms_file_record_current($db,$a,$file)['version']===1,'current version');
    fr_reject(fn()=>fr_write($db,$a,$file,1,'overwrite',99));
    fr_reject(fn()=>fr_write($db,$a,$file,3,'skip',99));
    fr_reject(fn()=>fr_write($db,$a,$folder,1,'bad',99));
    fr_reject(fn()=>fr_write($db,$a,$file,2,'long',3));
    fr_check(cms_file_record_current($db,$a,$file)['sha256']===$v['sha256'],'rejected writes preserve current');
    $v2=fr_write($db,$a,$file,2,"new\0bytes",9);
    cms_file_record_advance_inside($db,$a,$file,1,2);
    fr_check(fr_node($db,$a,$file)['revision']===2&&cms_file_record_current($db,$a,$file)['version']===2,'head advances by CAS');
    fr_reject(fn()=>cms_file_record_advance_inside($db,$a,$file,1,2));
    $copy=cms_file_record_insert_inside($db,$b,'','copy.bin','file');fr_policy($db,$b,$copy);
    fr_reject(fn()=>cms_file_record_copy_inside($db,$a,$file,$b,$copy,2,8));
    $receipt=cms_file_record_copy_inside($db,$a,$file,$b,$copy,2,9);
    fr_check($receipt['version']===1&&$receipt['sha256']===$v2['sha256'],'copy current only');
    fr_check((int)cms_query($db,'SELECT count(*) FROM core_workspace_versions WHERE workspace_id=? AND node_id=?',[$b,$copy])->fetchColumn()===1,'no inherited history');
    fr_check(cms_file_record_current($db,$b,$copy)['actor_id']===2,'copy actor');
    $out=cms_file_stream_temp();try {cms_file_record_verify($db,cms_file_record_current($db,$b,$copy),$out);rewind($out);fr_check(stream_get_contents($out)==="new\0bytes",'copied binary data');}finally {fclose($out);}
    fr_check(cms_file_record_current($db,$a,$file)['version']===2,'source unchanged');
    cms_file_record_move_inside($db,$a,$file,2,$folder,'renamed.bin');
    fr_check(fr_node($db,$a,$file)['name']==='renamed.bin'&&fr_node($db,$a,$file)['revision']===3,'rename preserves identity');
    fr_reject(fn()=>cms_file_record_move_inside($db,$a,$file,2,$folder,'stale.bin'));
    cms_file_record_trash_inside($db,$a,$folder,1,false);
    fr_check(fr_node($db,$a,$folder)['deleted_at']!==null,'trash retains tree');
    fr_reject(fn()=>cms_file_record_trash_inside($db,$a,$folder,2,false));
    cms_file_record_trash_inside($db,$a,$folder,2,true);
    fr_check(fr_node($db,$a,$folder)['deleted_at']===null,'restore identity');
    return [$folder,$file,$copy];
});
[$folder,$file,$copy]=$ids;
// Prepare bytes before the SQL transaction; the staged receipt must not be
// affected by replacing or closing the original stream. Recheck live quota.
$stream=fr_stream("prepared \xe2\x82\xac");$prepared=CmsFilePreparedSource::prepare($stream,100,true);
rewind($stream);cms_file_stream_write($stream,'different');fclose($stream);
fr_check(!$db->inTransaction(),'prepared outside transaction');
cms_transaction($db,function(PDO $db) use($a,$folder,$prepared): void {
    $node=cms_file_record_insert_inside($db,$a,$folder,'staged.txt','file');
    fr_reject(fn()=>cms_file_record_write_inside($db,$a,$node,1,1,$prepared,'text/plain',1));
    $v=cms_file_record_write_inside($db,$a,$node,1,1,$prepared,'text/plain',100);
    fr_check($v['sha256']===hash('sha256',"prepared \xe2\x82\xac"),'immutable stage receipt');
    $out=cms_file_stream_temp();try {cms_file_record_verify($db,cms_file_record_current($db,$a,$node),$out);rewind($out);fr_check(stream_get_contents($out)==="prepared \xe2\x82\xac",'immutable staged bytes');}finally{fclose($out);}
    cms_file_record_trash_inside($db,$a,$node,1,false);cms_file_record_purge_inside($db,$a,[$node]);
});
fr_reject(fn()=>cms_transaction($db,function(PDO $db)use($a,$folder) {$n=cms_file_record_insert_inside($db,$a,$folder,'failed.bin','file');fr_write($db,$a,$n,1,'x',0);}));
fr_check(cms_query($db,'SELECT 1 FROM core_workspace_nodes WHERE workspace_id=? AND name=?',[$a,'failed.bin'])->fetchColumn()===false,'failed creation rollback');
cms_transaction($db,function(PDO $db)use($a,$folder,$file,$b,$copy) {
    cms_file_record_trash_inside($db,$a,$folder,3,false);
    $tree=array_column(cms_file_tree_from_rows(cms_workspace_tree_rows($db,$a,$folder),$folder,true),'node_id');
    fr_check($tree===[$file,$folder],'descendant-first deletion plan');
    cms_file_record_purge_inside($db,$a,$tree);
    fr_check(fr_node($db,$a,$folder)===false&&fr_node($db,$a,$file)===false,'subtree deleted');
    fr_check(cms_file_record_current($db,$b,$copy)['version']===1,'other namespace unaffected');
});
fr_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n persistent file record, version, copy and lifecycle checks.\n";
