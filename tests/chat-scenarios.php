<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-chat-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function enabled($id): bool {return $id==='ai-chat';}
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
}
require $source.'/modules/ai-chat/actions.php';
require_once $source.'/system/content-backup.php';
require_once $source.'/system/core/backup-selection.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Chat scenario '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException $e){ck(true);return;}throw new LogicException('Unauthorized action accepted.');}
$db=cms_db();cms_module_prepare('ai-chat');
sps_storage_json_write(DR.'/data/config/module-state.dat',['ai-chat'=>true]);
cms_query($db,"INSERT OR IGNORE INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','module.ai-chat.interact')");
$alice=cms_account_create('alice','alice@example.test','fixture-password-one',true);
$bob=cms_account_create('bob','bob@example.test','fixture-password-two',true);
$carol=cms_account_create('carol','carol@example.test','fixture-password-three',true);
$write=static fn(callable $f)=>cms_transaction($db,$f);
$direct=$write(fn()=>cms_chat_open($db,$alice,'direct','','bob'));
ck($write(fn()=>cms_chat_open($db,$bob,'direct','','alice'))===$direct);
ck(cms_chat_member($db,$direct,$bob)===null&&cms_chat_member($db,$direct,$bob,false)['state']==='invited');
reject(fn()=>cms_chat_history($db,$direct,$bob,1,20));
reject(fn()=>$write(fn()=>cms_chat_message($db,$direct,$alice,'not accepted','en',bin2hex(random_bytes(16)),null)));
$write(fn()=>cms_chat_membership($db,$direct,$bob,'accept'));
$nonce=bin2hex(random_bytes(16));
$first=$write(fn()=>cms_chat_message($db,$direct,$alice,'PRIVATE-DIRECT','en',$nonce,null));
ck($write(fn()=>cms_chat_message($db,$direct,$alice,'PRIVATE-DIRECT','en',$nonce,null))['new']===false);
reject(fn()=>$write(fn()=>cms_chat_message($db,$direct,$alice,'changed','en',$nonce,null)));
ck(cms_chat_inbox($db,$bob,'users')[0]['unread']===1);
$write(fn()=>cms_chat_read($db,$direct,$bob,$first['id']));
ck(cms_chat_inbox($db,$bob,'users')[0]['unread']===0);
reject(fn()=>cms_chat_history($db,$direct,$carol,1,20));
$write(fn()=>cms_chat_set_block($db,$bob,'alice',true));
reject(fn()=>$write(fn()=>cms_chat_message($db,$direct,$alice,'blocked','en',bin2hex(random_bytes(16)),null)));
$write(fn()=>cms_chat_set_block($db,$bob,'alice',false));
$group=$write(fn()=>cms_chat_open($db,$alice,'mixed','Fixture group'));
$old=$write(fn()=>cms_chat_message($db,$group,$alice,'OLD-GROUP-HISTORY','en',bin2hex(random_bytes(16)),null));
$write(fn()=>cms_chat_invite($db,$group,$alice,'bob'));
$stamp=cms_chat_member_stamp($db,$group);
$write(fn()=>cms_chat_membership($db,$group,$bob,'accept'));
ck($stamp!==cms_chat_member_stamp($db,$group));
ck(cms_chat_history($db,$group,$bob,1,20)['items']===[]);
reject(fn()=>$write(fn()=>cms_chat_message($db,$group,$bob,'old quote','en',bin2hex(random_bytes(16)),$old['id'])));
reject(fn()=>$write(fn()=>cms_chat_message($db,$group,$alice,'foreign quote','en',bin2hex(random_bytes(16)),$first['id'])));
$own=$write(fn()=>cms_chat_message($db,$group,$bob,'SELECTED-MIXED','en',bin2hex(random_bytes(16)),null));
$reply=$write(fn()=>cms_chat_message($db,$group,$alice,'reply','en',bin2hex(random_bytes(16)),$own['id']));
$history=cms_chat_history($db,$group,$bob,1,20)['items'];
ck(count($history)===2&&$history[1]['quote_body']==='SELECTED-MIXED');
$found=$write(fn()=>cms_chat_search($db,$group,$bob,'SELECTED',1,1));
ck($found['total']===1&&(int)$found['items'][0]['id']===$own['id']);
ck($write(fn()=>cms_chat_search($db,$group,$bob,'OLD-GROUP-HISTORY',1,20))['total']===0);
ck($write(fn()=>cms_chat_search($db,$group,$bob,'PRIVATE-DIRECT',1,20))['total']===0);
ck($write(fn()=>cms_chat_search($db,$group,$bob,'%',1,20))['total']===0);
ck($write(fn()=>cms_chat_history_target($db,$group,$bob,$own['id'],1))===2);
ck($write(fn()=>cms_chat_history_target($db,$group,$bob,$first['id'],1))===null);
ck($write(fn()=>cms_chat_history_target($db,$group,$bob,$old['id'],1))===null);
reject(fn()=>$write(fn()=>cms_chat_search($db,$group,$carol,'SELECTED',1,20)));
$write(fn()=>cms_chat_remove_member($db,$group,$alice,'bob'));
reject(fn()=>$write(fn()=>cms_chat_search($db,$group,$bob,'SELECTED',1,20)));
ck(cms_chat_member($db,$group,$bob)===null);
reject(fn()=>cms_chat_history($db,$group,$bob,1,20));
$write(fn()=>cms_chat_invite($db,$group,$alice,'bob'));
$write(fn()=>cms_chat_membership($db,$group,$bob,'accept'));
ck(cms_chat_history($db,$group,$bob,1,20)['items']===[]);
$write(fn()=>cms_chat_membership($db,$group,$bob,'leave'));
ck(cms_chat_member($db,$group,$bob)===null);
$private=$write(fn()=>cms_chat_open($db,$alice,'ai','Private AI'));
$job=['prompt_revision'=>str_repeat('b',64),'stamp'=>str_repeat('c',64)];
$q=$write(fn()=>cms_chat_message($db,$private,$alice,'AI-PRIVATE','en',bin2hex(random_bytes(16)),null,$job));
$busy=$write(fn()=>cms_chat_message($db,$private,$alice,'Second concurrent question','en',bin2hex(random_bytes(16)),null,$job));
ck(!$busy['new']&&$busy['status']==='pending'&&count(cms_chat_history($db,$private,$alice,1,20)['items'])===1);
$write(fn()=>cms_chat_finish($db,$private,$alice,$q['id'],'AI answer','en'));
ck(count(cms_chat_history($db,$private,$alice,1,20)['items'])===2);
ck(cms_chat_member($db,$private,$bob)===null);
$catalog=cms_backup_catalog($db);
$hash=hash('sha256',$group);
ck(isset($catalog['modules']['ai-chat']['groups']['conversation']['items'][$hash]));
ck($catalog['modules']['contact-inbox']['version']===null);
$backup=sps_backup_create_selected(true,['module/ai-chat/group/conversation/'.$hash]);
$archive=DR.'/data/backups/'.$backup.'.zip';$manifest=sps_backup_verify_archive($archive);
ck($manifest['tables']['mod_ai_chat__conversations']['count']===1);
ck($manifest['tables']['mod_ai_chat__messages']['count']===3);
ck(!isset($manifest['tables']['mod_ai_chat__blocks']));
ck(cms_module_installed($db,'contact-inbox')===null&&!isset($manifest['tables'][cms_module_prefix('contact-inbox').'records']));
$stage=DR.'/chat-stage';sps_backup_unpack($archive,$stage);
$stream=file_get_contents($stage.'/selection/records.jsonl');
$proofs=array_values(array_filter(array_map(static fn($line)=>json_decode($line,true,32,JSON_THROW_ON_ERROR),explode("\n",trim($stream))),
    static fn($r)=>$r['kind']==='external'&&$r['target']==='core_accounts'));
ck(count($proofs)>0&&!array_filter($proofs,static fn($r)=>!isset($r['identity'])));
require_once dirname(__DIR__).'/system/core/backup-restore-plan.php';
foreach($proofs as $proof) ck(cms_backup_restore_dependency($db,$proof,DR));
$badProof=$proofs[0];$badProof['identity']=str_repeat('0',64);ck(!cms_backup_restore_dependency($db,$badProof,DR));
ck(str_contains($stream,'SELECTED-MIXED')&&!str_contains($stream,'PRIVATE-DIRECT')&&!str_contains($stream,'AI-PRIVATE'));
$write(fn()=>cms_chat_clear($db,$private,$alice));
ck(cms_chat_member($db,$private,$alice)===null);
ck($db->query('PRAGMA foreign_key_check')->fetch()===false);
echo "PASS: $n chat membership, privacy, quote, unread, idempotency and scoped ZIP scenarios.\n";
