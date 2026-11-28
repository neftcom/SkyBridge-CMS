<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-scoped-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return $id==='file_manager';}
}
require $source.'/system/core/content-management.php';
require_once $source.'/system/core/content-presets.php';
require_once $source.'/system/core/content-access-admin.php';
require_once $source.'/system/user-session.php';
function scope_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function scope_reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException $e){return;}throw new LogicException('Expected denial');}
$db=cms_db();
$alice=cms_account_create('alice','alice@example.test','fixture-password-one',true);
$bob=cms_account_create('bob','bob@example.test','fixture-password-two',true);
$uid=cms_page_seed()['uid'];
$a=cms_content_preset_create($db,$uid,['preset'=>'forum','title'=>'Forum A','independent_type'=>1,'independent_catalog'=>1,'enabled'=>1,'complete'=>'1']);
$b=cms_content_preset_create($db,$uid,['preset'=>'forum','title'=>'Forum B','independent_type'=>1,'independent_catalog'=>1,'enabled'=>1,'complete'=>'1']);
cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key=?",[$a['type']]);
cms_query($db,"UPDATE core_content_access SET visibility='registered' WHERE type_key=?",[$b['type']]);
cms_query($db,"INSERT INTO core_content_account_roles VALUES(?,?,'administrator')",[$a['type'],$alice]);
scope_check(cms_content_access_allowed($db,$alice,$a['type'],'settings')&&!cms_content_access_allowed($db,$alice,$b['type'],'settings'),'local admin isolation');
scope_check(!cms_content_access_can_read($db,$a['type'],$bob)&&cms_content_access_can_read($db,$b['type'],$bob),'registered vs assigned');
scope_check(array_keys(cms_content_manage_types($db,$alice))===[$a['type']],'only own management area');
scope_reject(fn()=>cms_content_manage_model($db,$alice,['manage_type'=>$b['type']]));
file_put_contents(DR.'/data/media/closed.txt','private fixture');
function scope_topic(PDO $db,array $section,string $title,string $body): string {
    return cms_content_save($db,['type_key'=>$section['type'],'type_revision'=>cms_content_type($db,$section['type'])['revision'],
        'entry_id'=>'','revision'=>0,'title'=>$title,'body'=>$body,'summary'=>'','locale'=>'en','state'=>'published','values'=>[],'sets'=>[$section['set']]]);
}
$one=scope_topic($db,$a,'A','<p><a href="/files/closed.txt">File</a></p>');
$two=scope_topic($db,$b,'B','<p>Text</p>');
scope_check(cms_content_public_entry($db,[],$one)===null&&cms_content_public_entry($db,[],$one,$alice)!==null,'anonymous and authorized data query');
scope_check(cms_content_page($db,[],1,20,true,null,'en',$bob)['total']===1,'mixed catalog cannot bypass permission');
scope_check(cms_media_marks(DR,['closed.txt'])===['/files/closed.txt'=>false],'anonymous original protected');
$token=str_repeat('a',64);
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true];
$_COOKIE['__Host-cms_user']=$token;
cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',[hash('sha256',$token),$alice,'https://example.test',time()+300]);
scope_check(cms_media_marks(DR,['closed.txt'],$db,true)===['/files/closed.txt'=>true],'authorized media delivery');
$GLOBALS['cms_host']['origin']='https://different.test';
scope_check(cms_media_marks(DR,['closed.txt'],$db,true)===['/files/closed.txt'=>false],'session cannot cross origins');
$GLOBALS['cms_host']['origin']='https://example.test';
$moderate=['entry_id'=>$two,'revision'=>1,'state'=>'hidden','complete'=>'1','queue_state'=>'published'];
scope_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_manage_action_inside($db,$alice,$a['type'],'scope_moderate_entry',$moderate)));
$moderate['entry_id']=$one;
cms_transaction($db,static fn(PDO $db)=>cms_content_manage_action_inside($db,$alice,$a['type'],'scope_moderate_entry',$moderate));
scope_check(cms_content_entry($db,$one)['state']==='archived'&&cms_content_entry($db,$two)['state']==='published','moderation cannot cross structure');
scope_check(cms_media_marks(DR,['closed.txt'],$db,true)===['/files/closed.txt'=>false],'archive revokes file access');
cms_query($db,"DELETE FROM core_content_account_roles WHERE type_key=? AND account_id=?",[$a['type'],$alice]);
scope_check(!cms_content_access_can_read($db,$a['type'],$alice)&&cms_content_manage_types($db,$alice)===[],'revocation immediate');
scope_reject(fn()=>cms_content_access_admin_save(['complete'=>'1','act'=>'assign_account','ctype'=>$a['type'],'login'=>'alice','role_key'=>'administrator','revision'=>1]));
scope_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: delegated section roles, visibility, management, session-bound files and revocation.\n";
