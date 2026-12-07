<?php
// Native domain integration. Temporary database; no provider/network calls.
if(PHP_SAPI!=='cli') exit(2);
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-discussion-bridge-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
copy($source.'/data/layout.json',DR.'/data/layout.json');
putenv('SPS_SITE_URL=https://example.test');
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['file_manager','site-editor','content-blocks','telegram'],true);}
}
require $source.'/system/core/discussion-bridge.php';
require_once $source.'/system/core/owner.php';
$n=0;function ck($ok,string $label): void {global $n;if(!$ok)throw new RuntimeException($label);++$n;}
function denied(callable $f): void {try {$f();}catch(DomainException|InvalidArgumentException $e){ck(true,'denied');return;}throw new RuntimeException('Expected refusal');}
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null,'home_uid'=>''];
$db=cms_db();
$tx=static fn(callable $f)=>cms_transaction($db,$f);
$actor=cms_account_create('bridge-alice','bridge-alice@example.test','fixture-password-one',true);
$other=cms_account_create('bridge-bob','bridge-bob@example.test','fixture-password-two',true);
$p='telegram';$bot=hash('sha256','telegram:123');$chat='-1001234567890';$thread='12';$now=time();
$code=$tx(fn(PDO $db)=>cms_discussion_bridge_issue($db,$p,$bot,$actor,'700',$now));
ck(strlen($code)===48,'private challenge');
ck(!$tx(fn(PDO $db)=>cms_discussion_bridge_pair($db,$p,$bot,'701',$code,$now+1)),'wrong Telegram identity denied');
ck(!$tx(fn(PDO $db)=>cms_discussion_bridge_pair($db,$p,$bot,'700',$code,$now+901)),'expired challenge denied');
$code=$tx(fn(PDO $db)=>cms_discussion_bridge_issue($db,$p,$bot,$actor,'700',$now));
$event=['kind'=>'pair','actor'=>'700','message'=>'10','code'=>$code];
ck($tx(fn(PDO $db)=>cms_discussion_bridge_identity_event($db,$p,$bot,$event,$now)),'correct private sender verifies');
ck(!$tx(fn(PDO $db)=>cms_discussion_bridge_identity_event($db,$p,$bot,$event,$now+1)),'identity command deduplicated');
ck(!$tx(fn(PDO $db)=>cms_discussion_bridge_pair($db,$p,$bot,'700',$code,$now+1)),'used code denied');
ck((int)cms_discussion_bridge_actor($db,$p,$bot,'700')['account']===$actor,'canonical user');
ck(cms_discussion_bridge_actor($db,'max',$bot,'700')===null,'provider isolation');
denied(fn()=>$tx(fn(PDO $db)=>cms_discussion_bridge_issue($db,$p,$bot,$other,'700',$now)));
ck(!str_contains((string)cms_query($db,"SELECT group_concat(payload) FROM core_records WHERE space='private' AND record_key LIKE 'discussion-bridge/%'")->fetchColumn(),$code),'plaintext code never persisted');
$board=cms_content_set_save($db,['set_key'=>'bridge-board','title'=>'Board','revision'=>0,'kind'=>'catalog']);
$topic=cms_content_save($db,['type_key'=>'forum','type_revision'=>cms_content_type($db,'forum')['revision'],
    'entry_id'=>'','revision'=>0,'title'=>'Bridge topic','summary'=>'','body'=>'<p>Text</p>','locale'=>'en','state'=>'published','values'=>[],'sets'=>[$board]],$actor);
$uid=cms_page_seed()['uid'];
$block=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,'config'=>['type'=>'forum','set'=>$board,'view'=>'forum']]);
$old=$tx(fn(PDO $db)=>cms_content_comment_inside($db,['type'=>'forum','set'=>$board],$topic,$actor,null,'Older reply','en'));
cms_content_moderate($db,'comment',['entry_id'=>$topic,'comment_id'=>$old,'revision'=>1,'state'=>'published']);
$map=$tx(fn(PDO $db)=>cms_discussion_bridge_map($db,$p,$bot,$chat,$thread,$block,$topic,'https://example.test','none'));
ck($map['baseline']===$old&&cms_discussion_bridge_candidate($db,$p,$bot,$map)===null,'no history export');
denied(fn()=>$tx(fn(PDO $db)=>cms_discussion_bridge_map($db,$p,$bot,$chat,$thread,$block,$topic,'https://example.test','none')));
$e=['chat'=>$chat,'thread'=>$thread,'message'=>'100','parent'=>null,'actor'=>'700','text'=>'New external reply','date'=>time()];
$id=$tx(fn(PDO $db)=>cms_discussion_bridge_receive($db,$p,$bot,$e));
ck(is_int($id)&&$id>$old,'canonical inbound reply');
ck($tx(fn(PDO $db)=>cms_discussion_bridge_receive($db,$p,$bot,$e))===null,'inbound deduplication');
ck((int)cms_query($db,'SELECT author_id FROM core_content_entries WHERE reply_no=?',[$id])->fetchColumn()===$actor,'canonical author');
ck(cms_query($db,'SELECT state FROM core_content_entries WHERE reply_no=?',[$id])->fetchColumn()==='pending','existing moderation policy');
cms_content_moderate($db,'comment',['entry_id'=>$topic,'comment_id'=>$id,'revision'=>1,'state'=>'published']);
ck(cms_discussion_bridge_candidate($db,$p,$bot,$map)===null,'inbound echo suppressed after approval');
$bad=array_replace($e,['message'=>'101','actor'=>'701']);
ck($tx(fn(PDO $db)=>cms_discussion_bridge_receive($db,$p,$bot,$bad))===null,'unlinked actor denied');
$unknown=array_replace($e,['message'=>'102','parent'=>'999']);
ck($tx(fn(PDO $db)=>cms_discussion_bridge_receive($db,$p,$bot,$unknown))===null,'unknown parent not flattened');
$out=$tx(fn(PDO $db)=>cms_content_comment_inside($db,['type'=>'forum','set'=>$board],$topic,$actor,$id,'Website reply','en'));
cms_content_moderate($db,'comment',['entry_id'=>$topic,'comment_id'=>$out,'revision'=>1,'state'=>'published']);
ck(cms_discussion_bridge_candidate($db,$p,$bot,$map)===$out,'new approved reply selected');
$preflight=$tx(fn(PDO $db)=>cms_discussion_bridge_reserve($db,$p,$bot,$map,$out));
ck($preflight!==null,'reservation before preflight');
ck($tx(fn(PDO $db)=>cms_core_external_claim_inside($db,cms_external_receipt_subject('discussion.bridge',$preflight['scope'],$preflight['attempt']),null,time())),'claim before preflight');
$tx(fn(PDO $db)=>cms_discussion_bridge_release_unsent($db,$p,$bot,$preflight));
ck(cms_external_attempt_phase($db,'discussion.bridge',$preflight['scope'],$preflight['attempt'])==='failed','confirmed unsent receipt retained');
ck(cms_discussion_bridge_candidate($db,$p,$bot,$map)===$out,'pre-send network outage leaves reply queued');
$job=$tx(fn(PDO $db)=>cms_discussion_bridge_reserve($db,$p,$bot,$map,$out));
ck($job['attempt']!==$preflight['attempt'],'new pre-send retry has separate identity');
ck($job!==null&&$job['parent']==='100'&&str_contains($job['text'],'comment-'.$out),'exact external parent and canonical link');
ck(cms_external_attempt_phase($db,'discussion.bridge',$job['scope'],$job['attempt'])==='started','common receipt');
ck(cms_discussion_bridge_candidate($db,$p,$bot,$map)===null,'pending never automatically retried');
ck($tx(fn(PDO $db)=>cms_discussion_bridge_reserve($db,$p,$bot,$map,$out))===null,'no duplicate claim');
$tx(fn(PDO $db)=>cms_discussion_bridge_resolve($db,$p,$bot,$topic,$out,$job['attempt'],'missing',null));
ck(cms_external_attempt_phase($db,'discussion.bridge',$job['scope'],$job['attempt'])==='abandoned','old receipt retained');
$retry=$tx(fn(PDO $db)=>cms_discussion_bridge_reserve($db,$p,$bot,$map,$out));
ck($retry['attempt']!==$job['attempt'],'explicit new attempt');
$tx(fn(PDO $db)=>cms_discussion_bridge_finish($db,$p,$bot,$retry,'200'));
ck(cms_discussion_bridge_candidate($db,$p,$bot,$map)===null,'confirmed send deduplicated');
ck(cms_discussion_bridge_get($db,$p,$bot,'in',cms_discussion_bridge_message($chat,'200'))['reply']===$out,'reverse message identity');
$tx(fn(PDO $db)=>cms_discussion_bridge_disable($db,$p,$bot,$map['route'],$map['generation']));
ck($tx(fn(PDO $db)=>cms_discussion_bridge_receive($db,$p,$bot,array_replace($e,['message'=>'103'])))===null,'disabled mapping denied');
$unlink=['kind'=>'unlink','actor'=>'700','message'=>'11'];
ck($tx(fn(PDO $db)=>cms_discussion_bridge_identity_event($db,$p,$bot,$unlink,$now+2)),'external link revoked');
ck(cms_discussion_bridge_actor($db,$p,$bot,'700')===null,'live revoke');
ck(!$tx(fn(PDO $db)=>cms_discussion_bridge_identity_event($db,$p,$bot,$unlink,$now+3)),'unlink replay denied');
// Exercise the shared ingress with a real private link and actual writer.
$maxBot=hash('sha256','max:8');$tick=time();$current=static fn()=>null;
$maxCode=$tx(fn(PDO $db)=>cms_discussion_bridge_issue($db,'max',$maxBot,$actor,'700',$tick));
$maxPair=['kind'=>'pair','actor'=>'700','message'=>'mid.1','code'=>$maxCode,'date'=>$tick];
cms_discussion_bridge_ingest($db,'max',$maxBot,$maxPair,$current,$tick);
ck(cms_discussion_bridge_actor($db,'max',$maxBot,'700')!==null,'shared ingress pairs MAX identity');
cms_discussion_bridge_ingest($db,'max',$maxBot,$maxPair,$current,$tick);
ck(cms_discussion_bridge_actor($db,'max',$maxBot,'700')!==null,'replayed pair does not alter identity');
$maxUnlink=['kind'=>'unlink','actor'=>'700','message'=>'mid.2','date'=>$tick-1];
cms_discussion_bridge_ingest($db,'max',$maxBot,$maxUnlink,$current,$tick);
ck(cms_discussion_bridge_actor($db,'max',$maxBot,'700')!==null,'delayed unlink cannot revoke newer link');
cms_discussion_bridge_ingest($db,'max',$maxBot,array_replace($maxUnlink,['date'=>$tick+61]),$current,$tick);
ck(cms_discussion_bridge_actor($db,'max',$maxBot,'700')!==null,'future unlink refused');
cms_discussion_bridge_ingest($db,'max',$maxBot,array_replace($maxUnlink,['date'=>$tick]),$current,$tick);
ck(cms_discussion_bridge_actor($db,'max',$maxBot,'700')===null,'current unlink revokes link');
ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'core FK integrity');
echo "PASS: $n common discussion bridge native checks.\n";
