<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);define('DR',$root);
require_once $root.'/modules/ai-chat/guest.php';
require_once $root.'/system/core/function-policy.php';
trait CoreBatchCount {
    public int $reads=0,$writes=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (preg_match('/^\s*(SELECT|WITH)\b/i',$query)) ++$this->reads;
        elseif (preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i',$query)) ++$this->writes;
        return parent::prepare($query,$options);
    }
}
if (($argv[1]??'')==='--bridge') {
    require __DIR__.'/sqlite-bridge.php';class CoreBatchPDO extends CmsFixturePDO {use CoreBatchCount;}$db=new CoreBatchPDO();
} else {
    class CoreBatchPDO extends PDO {use CoreBatchCount;}
    $db=new CoreBatchPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF');foreach(cms_core_base_sql() as $sql) $db->exec($sql);
    $db->exec(file_get_contents($root.'/modules/ai-chat/schema.sql'));
}
$n=0;function bu_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function bu_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e){bu_check(true,'reject');return;}throw new RuntimeException('Expected rejection');}
function bu_id(int $i): string {return sprintf('%032x',$i);}
$now=time();cms_access_initialize($db);
cms_transaction($db,static function(PDO $db) use($now): void {
    foreach(range(1,401) as $i) {
        cms_query($db,'INSERT INTO core_accounts(id,login,email,password_hash,email_checked,banned_until,created_at) VALUES(?,?,?,?,?,?,1)',[$i,'u'.$i,'u'.$i.'@example.test','fixture',$i%7===0?0:1,$i%11===0?$now+500:0]);
        cms_access_relation_replace_inside($db,'site.account.groups',[$i],['members']);
    }
    cms_query($db,'INSERT INTO core_site_owner(singleton,account_id) VALUES(1,401)');
    cms_access_relation_replace_inside($db,'site.role.permissions',['member'],['page.restricted','files.private','module.ai-chat.interact']);
    cms_query($db,"INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES('site','','duty','Duty')");
    cms_access_relation_replace_inside($db,'site.role.permissions',['duty'],['module.ai-chat.support']);
    cms_query($db,"INSERT INTO core_group_records(kind,group_id,title) VALUES('site','duty','Duty')");
    cms_access_relation_replace_inside($db,'site.group.roles',['duty'],['duty']);
    foreach(range(1,400) as $i) {
        if ($i%2===0) cms_access_relation_replace_inside($db,'site.account.roles',[$i],['duty']);
        elseif ($i%3===0) cms_access_relation_replace_inside($db,'site.account.groups',[$i],['members','duty']);
        if ($i%13===0) {
            cms_query($db,'INSERT INTO core_account_individual(account_id) VALUES(?)',[$i]);
            cms_access_relation_replace_inside($db,'site.account.individual',[$i],$i%2===0?['module.ai-chat.interact','module.ai-chat.support']:['module.ai-chat.support']);
        }
    }
});
$keys=['files.private','page.restricted','files.upload','module.ai-chat.interact','module.ai-chat.support','nonexistent.permission'];
foreach([1,2,3,7,11,13,26,401,999] as $actor) {
    $expected=[];foreach($keys as $k) $expected[$k]=cms_access_allowed($db,$actor,$k);
    $db->reads=0;$actual=cms_access_allowed_many($db,$actor,$keys);
    bu_check($actual===$expected&&$db->reads===1,'permission projection');
}
foreach([1,2,7,11,13,401,999] as $actor) {
    $db->reads=0;$valid=cms_access_public_actor($db,$actor);$allowed=cms_access_allowed($db,$actor,'files.private');$before=$db->reads;
    $db->reads=0;$actual=cms_access_actor_permission($db,$actor,'files.private');
    bu_check($actual===['valid'=>$valid,'allowed'=>$allowed]&&$before===2&&$db->reads===1,'one eligibility and capability snapshot');
}
$db->reads=0;bu_check(cms_access_allowed_many($db,1,['unknown'])===['unknown'=>false]&&$db->reads===0,'unknown permission');
bu_reject(fn()=>cms_access_allowed_many($db,1,[1]));
$measure=[];$requested=['module.ai-chat.interact','module.ai-chat.support'];
foreach([1,20,100,401] as $count) {
    $rows=cms_query($db,'SELECT id,login FROM core_accounts ORDER BY id LIMIT ?',[$count])->fetchAll();
    $db->reads=0;$old=[];
    foreach($rows as $r) {
        // Both scalar predicates are intentionally measured even if the first denies.
        $x=cms_access_allowed($db,(int)$r['id'],$requested[0]);$y=cms_access_allowed($db,(int)$r['id'],$requested[1]);
        if ($x&&$y) $old[$r['id']]=$r;
    }
    $before=$db->reads;$db->reads=0;$all=cms_access_accounts_with($db,$requested);$after=$db->reads;
    $actual=array_filter(array_column($all,null,'id'),static fn($r)=>(int)$r['id']<=$count);ksort($actual,SORT_NUMERIC);
    bu_check($actual===$old&&$before===2*$count&&$after===1,'eligible catalog');$measure[]="$count:$before->$after";
}
bu_check(cms_access_accounts_with($db,['unknown'])===[],'unknown catalog requirement');
cms_transaction($db,static function(PDO $db) use($requested): void {
    cms_access_relation_replace_inside($db,'site.account.roles',[2],[]);
    bu_check(!cms_access_allowed_many($db,2,$requested)[$requested[1]]&&!in_array(2,array_column(cms_access_accounts_with($db,$requested),'id'),true),'live revoked permission');
    cms_access_relation_replace_inside($db,'site.account.roles',[2],['duty']);
});
// Revocation scopes are compared with the previous exact SQL predicates.
$origin='https://example.test';$other='https://other.example.test';
$fixtures=[];foreach(range(1,401) as $id) {$fixtures[]=[hash('sha256','session-'.$id),$id,$id%2===0?$origin:$other,$id%5===0?$now-1:$now+500];}
$scopes=[['account',[2],'account_id=?',[2]],['origin',[$origin],'origin=?',[$origin]],['expired',[$now],'expires_at<=?',[$now]],['token',[hash('sha256','session-2'),$origin],'token_hash=? AND origin=?',[hash('sha256','session-2'),$origin]],['role',['duty'],'account_id IN (SELECT account_id FROM core_account_roles WHERE role_id=? UNION SELECT ag.account_id FROM core_account_groups ag JOIN core_group_roles gr ON gr.group_id=ag.group_id WHERE gr.role_id=?)',['duty','duty']],['group',['duty'],'account_id IN (SELECT account_id FROM core_account_groups WHERE group_id=?)',['duty']],['all',[],'1',[]]];
foreach($scopes as [$kind,$args,$where,$bind]) {
    cms_transaction($db,static function(PDO $db) use($fixtures,$kind,$args,$where,$bind): void {
        cms_session_revoke($db,'all');cms_insert_batches($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES',$fixtures);
        $expected=array_column(cms_query($db,'SELECT token_hash FROM core_user_sessions WHERE NOT ('.$where.') ORDER BY token_hash',$bind)->fetchAll(),'token_hash');
        $db->writes=0;$deleted=cms_session_revoke($db,$kind,$args);
        bu_check($db->writes===(in_array($kind,['token','expired'],true)?1:3)&&$deleted===count($fixtures)-count($expected),'session scope SQL');
        bu_check($expected===$db->query('SELECT token_hash FROM core_user_sessions ORDER BY token_hash')->fetchAll(PDO::FETCH_COLUMN),'session scope equivalence');
    });
}
bu_reject(fn()=>cms_session_revoke($db,'account',['2']));bu_reject(fn()=>cms_session_revoke($db,'all',[2]));bu_reject(fn()=>cms_session_revoke($db,'unknown',[]));
// Shared pure validators retain their exact prior encodings.
foreach([0,'0',5,'5',PHP_INT_MAX,(string)PHP_INT_MAX] as $v) bu_check(cms_input_integer($v)===(int)$v,'integer');
foreach([-1,'-1','1.5',[],null,'99999999999999999999999'] as $v) bu_reject(fn()=>cms_input_integer($v));
$v=['unicode'=>'Тест','num'=>1];$policy=['section'=>false];bu_check(cms_function_policy_token($v,$policy)===hash('sha256',json_encode([$v,$policy],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)),'digest equivalence');
// Exercise the real chat authorization and common writer on both physical
// layouts. Test fixtures never invent a guest account or a membership.
$a=bu_id(1001);$b=bu_id(1002);$g=bu_id(1003);$h=bu_id(1004);$page=bu_id(2000);
cms_transaction($db,static function(PDO $db) use($a,$b,$g,$h,$page,$now,$origin): void {
    foreach([$a,$b] as $id) {
        cms_query($db,"INSERT INTO core_group_records(kind,group_id,title) VALUES('chat',?,'')",[$id]);
        cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,created_at) VALUES(?,'mixed','Chat',1)",[$id]);
        cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id,role,state) VALUES('chat',?,1,'owner','active')",[$id]);
    }
    cms_query($db,"INSERT INTO core_group_memberships(kind,group_id,account_id,role,state) VALUES('chat',?,2,'member','active')",[$a]);
    cms_fixture_document_insert($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'fixture','Fixture','Fixture',1,1,1,0,1,'{}')",[$page]);
    cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position) VALUES(1,?,'ai-chat',1)",[$page]);
    foreach([$g,$h] as $id) cms_query($db,"INSERT INTO mod_ai_chat__conversations(chat_id,domain,kind,block_id,block_revision,origin,mode,title,created_at,expires_at) VALUES(?,'guest','guest',1,1,?,'ai','Guest',1,?)",[$id,$origin,$now+500]);
});
$write=static fn(callable $f)=>cms_transaction($db,$f);$job=['prompt_revision'=>'p','stamp'=>'s'];$nonce=bu_id(12);
$q=$write(fn()=>cms_chat_message($db,$a,1,'question','en',$nonce,null,$job));
bu_check($q['new']&&$q['status']==='pending','member pending');
bu_check($write(fn()=>cms_chat_message($db,$a,1,'question','en',$nonce,null,$job))===['id'=>$q['id'],'new'=>false,'status'=>'pending'],'member replay');
bu_reject(fn()=>$write(fn()=>cms_chat_message($db,$a,1,'changed','en',$nonce,null,$job)));
bu_reject(fn()=>$write(fn()=>cms_chat_message($db,$a,1,'question','en',$nonce,null,null)));
bu_check(!$write(fn()=>cms_chat_message($db,$a,1,'busy','en',bu_id(13),null,$job))['new'],'member pending guard');
$q2=$write(fn()=>cms_chat_message($db,$a,2,'other actor','en',$nonce,null,$job));bu_check($q2['new'],'per actor pending');
bu_reject(fn()=>$write(fn()=>cms_chat_finish($db,$a,2,$q['id'],'wrong','en')));
bu_check($write(fn()=>cms_core_external_claim_inside($db,cms_external_receipt_subject('ai-chat.member',$a,$q['id']),1,time())),'member claim');
$write(fn()=>cms_chat_finish($db,$a,1,$q['id'],'answer','en'));bu_check(cms_chat_history($db,$a,1,1,20)['items'][0]['job_status']==='complete','member complete');
bu_reject(fn()=>$write(fn()=>cms_chat_finish($db,$a,1,$q['id'],'duplicate','en')));
$write(fn()=>cms_chat_read($db,$a,1,$q['id']));bu_check((int)cms_query($db,'SELECT read_through FROM core_chat_members WHERE chat_id=? AND account_id=1',[$a])->fetchColumn()===$q['id'],'member read marker');
bu_reject(fn()=>$write(fn()=>cms_chat_message($db,$b,1,'cross','en',bu_id(14),$q['id'])));
cms_query($db,'UPDATE mod_ai_chat__jobs SET created_at=? WHERE message_id=?',[$now-500,$q2['id']]);
$next=$write(fn()=>cms_chat_message($db,$a,2,'after expiry','en',bu_id(15),null,$job));bu_check($next['new']&&cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=?',[$q2['id']])->fetchColumn()==='error','member expiration');
cms_chat_store_fail($db,false,$a,1,$next['id']);bu_check(cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=?',[$next['id']])->fetchColumn()==='pending','failure scoped to actor');
cms_chat_store_fail($db,false,$a,2,$next['id']);bu_check(cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=?',[$next['id']])->fetchColumn()==='error','member failure');
$thread=['chat_id'=>$g,'mode'=>'ai'];$post=['question'=>'visitor','language'=>'en','request_key'=>bu_id(12),'reply_to'=>''];
$guest=$write(fn()=>cms_chat_guest_message($db,$thread,'guest',$post,$job));bu_check($guest['new']&&$guest['status']==='pending','guest append');
bu_check(!$write(fn()=>cms_chat_guest_message($db,$thread,'guest',$post,$job))['new'],'guest replay');
bu_reject(fn()=>$write(fn()=>cms_chat_guest_message($db,$thread,'guest',array_replace($post,['question'=>'changed']),$job)));
bu_reject(fn()=>$write(fn()=>cms_chat_guest_message($db,$thread,'duty',$post)));
bu_check(!$write(fn()=>cms_chat_guest_message($db,$thread,'guest',array_replace($post,['request_key'=>bu_id(13)]),$job))['new'],'guest pending guard');
bu_check($write(fn()=>cms_core_external_claim_inside($db,cms_external_receipt_subject('ai-chat.guest',$g,$guest['id']),null,time())),'guest claim');
$write(fn()=>cms_chat_store_finish_inside($db,true,$g,0,$guest['id'],'answer','en'));
bu_check(cms_chat_guest_history($db,$g,1,20)['items'][0]['job_status']==='complete','guest complete');
bu_reject(fn()=>$write(fn()=>cms_chat_store_finish_inside($db,true,$g,0,$guest['id'],'duplicate','en')));
bu_reject(fn()=>$write(fn()=>cms_chat_guest_message($db,['chat_id'=>$h,'mode'=>'ai'],'guest',array_replace($post,['reply_to'=>(string)$guest['id']]),$job)));
$write(fn()=>cms_chat_store_read_inside($db,true,$g,0,$guest['id']));bu_check((int)cms_query($db,'SELECT read_through FROM mod_ai_chat__conversations WHERE chat_id=?',[$g])->fetchColumn()===$guest['id'],'guest read marker');
$guest2=$write(fn()=>cms_chat_guest_message($db,$thread,'guest',array_replace($post,['request_key'=>bu_id(13)]),$job));
cms_query($db,'UPDATE mod_ai_chat__jobs SET created_at=? WHERE message_id=?',[$now-500,$guest2['id']]);
$guest3=$write(fn()=>cms_chat_guest_message($db,$thread,'guest',array_replace($post,['request_key'=>bu_id(14)]),$job));
bu_check($guest3['new']&&cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=?',[$guest2['id']])->fetchColumn()==='error','guest expiration');
cms_chat_store_fail($db,true,$h,0,$guest3['id']);bu_check(cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=?',[$guest3['id']])->fetchColumn()==='pending','failure scoped to thread');
cms_chat_store_fail($db,true,$g,0,$guest3['id']);bu_check(cms_query($db,'SELECT status FROM mod_ai_chat__jobs WHERE message_id=?',[$guest3['id']])->fetchColumn()==='error','guest failure');
// Exercise module policy through the shared retained membership writer.
$group=$write(fn()=>cms_chat_open($db,1,'mixed','Membership fixture'));
$write(fn()=>cms_chat_invite($db,$group,1,'u2'));
$write(fn()=>cms_chat_membership($db,$group,2,'accept'));
$write(fn()=>cms_chat_membership($db,$group,2,'claim'));
bu_check(cms_chat_membership_store()->activeOwner($db,$group)===1,'eligible chat owner protected');
cms_query($db,'UPDATE core_accounts SET banned_until=? WHERE id=1',[$now+500]);
$write(fn()=>cms_chat_membership($db,$group,2,'claim'));
bu_check(cms_chat_membership_store()->activeOwner($db,$group)===2,'ineligible chat owner retired');
cms_query($db,'UPDATE core_accounts SET banned_until=0 WHERE id=1');
$write(fn()=>cms_chat_membership($db,$group,2,'leave'));
bu_check(cms_chat_membership_store()->activeOwner($db,$group)===1,'chat succession preserves scope');
bu_check(cms_chat_member($db,$group,2)===null&&cms_chat_membership_store()->activeOwner($db,$a)===1,'left member and unrelated chat');
bu_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo 'PASS: '.$n.' common ACL/session/chat/validator checks; duty permission catalog '.implode(', ',$measure).".\n";
