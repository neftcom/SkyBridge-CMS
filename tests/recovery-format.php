<?php
if (PHP_SAPI!=='cli') exit;
define('DR',sys_get_temp_dir().'/cms-recovery-format-'.bin2hex(random_bytes(12)));
mkdir(DR,0700);
require dirname(__DIR__).'/system/core/backup-recovery.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Recovery format '.($n+1));++$n;}
function rejected(callable $fn): void {try {$fn();}catch(RuntimeException|InvalidArgumentException|DomainException $e){ck(true);return;}throw new LogicException('Invalid recovery input accepted.');}
try {
    foreach(['stage-one','Test_2','A'] as $name) ck(cms_recovery_name($name)===$name);
    foreach(['','../site','.hidden','/tmp/site','x/y','a.b',str_repeat('x',81),[],null] as $name) rejected(fn()=>cms_recovery_name($name));
    $stage=DR.'/stage';mkdir($stage,0700);
    cms_recovery_write($stage.'/fixture','fixture bytes');
    ck(file_get_contents($stage.'/fixture')==='fixture bytes'&&(fileperms($stage.'/fixture')&0077)===0);
    ck(cms_recovery_digest($stage.'/fixture')===hash('sha256','fixture bytes'));
    rejected(fn()=>cms_recovery_write($stage.'/fixture','replacement'));
    ck(file_get_contents($stage.'/fixture')==='fixture bytes');
    symlink($stage.'/fixture',DR.'/link');rejected(fn()=>cms_recovery_digest(DR.'/link'));
    $existing=DR.'/existing';mkdir($existing,0700);file_put_contents($existing.'/sentinel','keep');
    rejected(fn()=>cms_recovery_publish($stage,$existing,['status'=>'STAGED']));
    ck(file_get_contents($existing.'/sentinel')==='keep');
    unlink($stage.'/recovery.json');
    cms_recovery_publish($stage,DR.'/published',['status'=>'STAGED']);
    ck(!is_dir($stage)&&is_file(DR.'/published/recovery.json')&&file_get_contents(DR.'/published/fixture')==='fixture bytes');
    ck(json_decode(file_get_contents(DR.'/published/recovery.json'),true)===['status'=>'STAGED']);
    $tree=DR.'/published/data';mkdir($tree,0700);mkdir($tree.'/media',0700);
    cms_recovery_write($tree.'/media/document.txt','data');
    $seal=cms_recovery_inventory(DR.'/published');
    ck($seal['files']===1&&$seal['directories']===1&&$seal['bytes']===4);
    ck(cms_recovery_inventory(DR.'/published')===$seal);
    file_put_contents($tree.'/media/document.txt','changed');ck(cms_recovery_inventory(DR.'/published')!==$seal);
    symlink($tree.'/media/document.txt',$tree.'/alias');rejected(fn()=>cms_recovery_inventory(DR.'/published'));unlink($tree.'/alias');
    cms_recovery_write($tree.'/site.sqlite3-wal','unsafe');rejected(fn()=>cms_recovery_inventory(DR.'/published'));
    echo "PASS: $n recovery names, protected writes, hashes, sealed tree and non-overwriting publication checks.\n";
} finally {sps_backup_remove_tree(DR);}
