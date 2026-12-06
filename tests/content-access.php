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
require_once $source.'/system/core/search.php';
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
cms_query($db,"INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type',?,'account',?,'administrator')",[$a['type'],$alice]);
scope_check(cms_content_access_allowed($db,$alice,$a['type'],'settings')&&!cms_content_access_allowed($db,$alice,$b['type'],'settings'),'local admin isolation');
scope_check(!cms_content_access_can_read($db,$a['type'],$bob)&&cms_content_access_can_read($db,$b['type'],$bob),'registered vs assigned');
scope_check(array_keys(cms_content_manage_types($db,$alice))===[$a['type']],'only own management area');
scope_reject(fn()=>cms_content_manage_model($db,$alice,['manage_type'=>$b['type']]));
require_once __DIR__.'/media-record-fixture.php';
$fixtureAddress=fixture_media($db,'closed.txt','private fixture')['address'];
$fixtureUrl=cms_media_url($fixtureAddress);
function scope_topic(PDO $db,array $section,string $title,string $body): string {
    return cms_content_save($db,['type_key'=>$section['type'],'type_revision'=>cms_content_type($db,$section['type'])['revision'],
        'entry_id'=>'','revision'=>0,'title'=>$title,'body'=>$body,'summary'=>'','locale'=>'en','state'=>'published','values'=>[],'sets'=>[$section['set']]]);
}
$one=scope_topic($db,$a,'A','<p>AssignedNeedle <a href="'.$fixtureUrl.'">File</a></p>');
$two=scope_topic($db,$b,'B','<p>RegisteredNeedle</p>');
scope_check(cms_content_public_entry($db,[],$one)===null&&cms_content_public_entry($db,[],$one,$alice)!==null,'anonymous and authorized data query');
scope_check(cms_content_page($db,[],1,20,true,null,'en',$bob)['total']===1,'mixed catalog cannot bypass permission');
scope_check(cms_media_marks(DR,[$fixtureAddress])===[$fixtureUrl=>false],'anonymous original protected');
$token=str_repeat('a',64);
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true];
$_COOKIE['__Host-cms_user']=$token;
cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',[hash('sha256',$token),$alice,'https://example.test',time()+300]);
scope_check(cms_media_marks(DR,[$fixtureAddress],$db,true)===[$fixtureUrl=>true],'authorized media delivery');
$GLOBALS['cms_host']['origin']='https://different.test';
scope_check(cms_media_marks(DR,[$fixtureAddress],$db,true)===[$fixtureUrl=>false],'session cannot cross origins');
$GLOBALS['cms_host']['origin']='https://example.test';
// The HTTP view must use the current session, not a caller-supplied ID.
function scope_search(string $query,string $kind): array {
    $view=cms_search_view(['q'=>$query,'kind'=>$kind,'actor'=>1]);
    scope_check($view['error']==='','search available');
    return $view['items'];
}
$comment=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,['type'=>$a['type']],$one,$alice,null,'CommentNeedle'));
cms_query($db,"UPDATE core_content_entries SET state='published' WHERE reply_no=?",[$comment]);
$child=cms_transaction($db,static fn(PDO $db)=>cms_content_comment_inside($db,['type'=>$a['type']],$one,$alice,$comment,'NestedNeedle'));
cms_query($db,"UPDATE core_content_entries SET state='published' WHERE reply_no=?",[$child]);
scope_check(count(scope_search('AssignedNeedle','core-content'))===1,'assigned reader finds content');
scope_check(count(scope_search('RegisteredNeedle','core-content'))===1,'registered reader finds content');
scope_check(count(scope_search('CommentNeedle','core-comment'))===1,'assigned reader finds comments');
scope_check(count(scope_search('closed','document'))===1,'assigned reader finds permitted attachment');
scope_check(iterator_to_array(sps_search_public_items('core-content'),false)===[],'public adapter never inherits signed session');
require_once dirname(__DIR__).'/system/core/api.php';
scope_check(cms_core_api_call('search.query',['q'=>'AssignedNeedle','kind'=>'core-content'])['items']===[],'public query API never inherits signed session');
scope_check(cms_core_api_call('search.evidence',['question'=>'AssignedNeedle'],CmsCoreApiContext::anonymous('https://example.test'))['sources']===[],'public evidence API never inherits signed session');
try {cms_core_api_call('search.query',['q'=>'AssignedNeedle','actor'=>$alice]);throw new LogicException('Actor injection accepted');}
catch(InvalidArgumentException $e) {scope_check(true,'public API rejects actor injection');}
$context=CmsCoreApiContext::session($db,'https://example.test');
scope_check(count(cms_core_api_call('search.query',['q'=>'AssignedNeedle','kind'=>'core-content'],$context)['items'])===1,'session API shares HTTP search visibility');
scope_check(cms_core_api_call('search.evidence',['question'=>'AssignedNeedle'],$context)['sources']===[],'public evidence never inherits session context');
$apiModel=cms_core_api_call('content.management',['manage_type'=>$a['type']],$context)['model'];
scope_check(isset($apiModel['settings']['revision'])&&array_keys($apiModel['types'])===[$a['type']],'API management shares delegated type access');
scope_reject(fn()=>cms_core_api_call('content.management',['manage_type'=>$b['type']],$context));
scope_reject(fn()=>cms_core_api_call('content.management',[],CmsCoreApiContext::anonymous()));
scope_check(iterator_to_array(cms_search_block_items('core-content',true,[],null,null,$alice),false)===[],'sitemap never inherits actor');
cms_query($db,"UPDATE core_content_entries SET state='archived' WHERE reply_no=?",[$comment]);
scope_check(scope_search('NestedNeedle','core-comment')===[],'hidden ancestor excludes nested reply');
cms_query($db,"UPDATE core_content_entries SET state='published' WHERE reply_no=?",[$comment]);
scope_check(count(scope_search('NestedNeedle','core-comment'))===1,'visible nested reply restored');
$bobToken=str_repeat('b',64);
cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',[hash('sha256',$bobToken),$bob,'https://example.test',time()+300]);
$_COOKIE['__Host-cms_user']=$bobToken;
scope_check(scope_search('AssignedNeedle','all')===[]&&scope_search('CommentNeedle','all')===[]&&scope_search('closed','document')===[],'unauthorized visitor sees no result or excerpt');
scope_check(count(scope_search('RegisteredNeedle','core-content'))===1,'registered material visible to second user');
unset($_COOKIE['__Host-cms_user']);
scope_check(scope_search('RegisteredNeedle','all')===[]&&scope_search('AssignedNeedle','all')===[],'anonymous cannot use actor parameter');
$_COOKIE['__Host-cms_user']=$token;
$GLOBALS['cms_host']['origin']='https://different.test';
scope_check(scope_search('AssignedNeedle','all')===[],'wrong origin session denied in search');
$GLOBALS['cms_host']['origin']='https://example.test';
$typed=scope_topic($db,$a,'TypedNeedle','<p>TypedBodyNeedle</p>');
$route=['slug'=>'scope-typed','presentation'=>'standard','access'=>2,'published'=>1,'sitemap'=>1,'menu'=>0,'revision'=>0];
$pageUid=cms_transaction($db,static fn(PDO $db)=>cms_content_page_save_inside($db,$typed,$route));
scope_check(count(scope_search('TypedNeedle','page'))===1,'typed page requires both page and structure rights');
$_COOKIE['__Host-cms_user']=$bobToken;
scope_check(scope_search('TypedNeedle','all')===[],'page permission alone is insufficient');
$_COOKIE['__Host-cms_user']=$token;
cms_query($db,"DELETE FROM core_group_memberships WHERE kind='site' AND account_id=? AND group_id='members'",[$alice]);
scope_check(scope_search('TypedNeedle','all')===[],'structure permission alone is insufficient');
cms_query($db,"INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',?,'members')",[$alice]);
cms_query($db,'UPDATE core_user_sessions SET expires_at=? WHERE token_hash=?',[time()-1,hash('sha256',$token)]);
scope_check(scope_search('AssignedNeedle','all')===[],'expired session denied');
scope_reject(fn()=>cms_core_api_call('content.management',[],$context));
scope_check(cms_core_api_call('search.query',['q'=>'AssignedNeedle'],$context)['items']===[],'same context revalidates expired session');
cms_query($db,'UPDATE core_user_sessions SET expires_at=? WHERE token_hash=?',[time()+300,hash('sha256',$token)]);
$moderate=['entry_id'=>$two,'revision'=>1,'state'=>'hidden','complete'=>'1','queue_state'=>'published'];
scope_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_content_manage_action_inside($db,$alice,$a['type'],'scope_moderate_entry',$moderate)));
$moderate['entry_id']=$one;
cms_transaction($db,static fn(PDO $db)=>cms_content_manage_action_inside($db,$alice,$a['type'],'scope_moderate_entry',$moderate));
scope_check(cms_content_entry($db,$one)['state']==='archived'&&cms_content_entry($db,$two)['state']==='published','moderation cannot cross structure');
scope_check(cms_media_marks(DR,[$fixtureAddress],$db,true)===[$fixtureUrl=>false],'archive revokes file access');
cms_query($db,"DELETE FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='account' AND type_key=? AND account_id=?",[$a['type'],$alice]);
scope_check(!cms_content_access_can_read($db,$a['type'],$alice)&&cms_content_manage_types($db,$alice)===[],'revocation immediate');
scope_check(scope_search('TypedNeedle','all')===[]&&scope_search('NestedNeedle','all')===[],'search revocation immediate');
scope_reject(fn()=>cms_content_access_admin_save(['complete'=>'1','act'=>'assign_account','ctype'=>$a['type'],'login'=>'alice','role_key'=>'administrator','revision'=>1]));
// Inline moderation follows the same scope as the object and has a distinct text-only role.
if (!defined('HTTPS')) define('HTTPS',true);
require_once $source.'/system/core/content-inline.php';
cms_query($db,"INSERT OR REPLACE INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type',?,'account',?,'moderator')",[$a['type'],$bob]);
$inline=cms_inline_access($db,$a['type'],$bob);
scope_check($inline['moderate']&&$inline['edit']&&!$inline['fields_editable'],'moderator can correct text without a field editing grant');
scope_check(!cms_inline_access($db,$b['type'],$bob)['moderate']&&!cms_inline_access($db,$a['type'],null)['edit'],'other scopes and anonymous visits receive no inline actions');
scope_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: delegated section roles, visibility, management, session-bound files and revocation.\n";
