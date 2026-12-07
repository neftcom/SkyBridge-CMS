<?php
// Real private credential storage, simulated provider, no real HTTP.
if(PHP_SAPI!=='cli') exit(2);
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-max-connection-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data',0700,true);
register_shutdown_function(static function() {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
});
putenv('SPS_MAX_BOT_TOKEN');putenv('SPS_SITE_URL=https://example.test');
require $source.'/modules/max/forum-connection.php';
$n=0;
function ck(bool $b,string $label): void {global $n;if(!$b) throw new LogicException($label);++$n;}
function denied(callable $f,string $label): void {
    try {$f();}catch(DomainException|InvalidArgumentException|RuntimeException $e){ck(true,$label);return;}
    throw new LogicException('Expected refusal: '.$label);
}
$origin='https://example.test';$endpoint=$origin.'/modules/max/forum-hook.php';$subs=[];$secret='';$calls=[];$failure=null;$bot=8;
$api=static function($method,$path,$body,$token)use(&$subs,&$secret,&$calls,&$failure,&$bot,$endpoint): array {
    ck($token==='fixture-token','exact credential');$calls[]=$method.' '.$path;
    if($method==='GET'&&$path==='/me') return ['ok'=>true,'result'=>['user_id'=>$bot,'is_bot'=>true]];
    if($method==='GET'&&$path==='/subscriptions') {
        if($failure==='read') throw new RuntimeException('read failed');
        return ['ok'=>true,'result'=>['subscriptions'=>$subs]];
    }
    if($method==='POST'&&$path==='/subscriptions') {
        ck($body['url']===$endpoint&&$body['update_types']===['message_created'],'fixed provider endpoint and events');
        ck(preg_match('/^[a-f0-9]{64}$/D',$body['secret'])===1,'strong secret');
        if($failure==='post') throw new RuntimeException('ambiguous post');
        $secret=$body['secret'];$subs=[['url'=>$endpoint,'update_types'=>['message_created']]];
        return ['ok'=>true,'result'=>['success'=>true]];
    }
    if($method==='DELETE'&&$path==='/subscriptions?url='.rawurlencode($endpoint)) {
        if($failure==='delete') throw new RuntimeException('ambiguous delete');
        $subs=[];$secret='';return ['ok'=>true,'result'=>['success'=>true]];
    }
    throw new LogicException('Unexpected provider request');
};
$verify=static fn($token)=>null;
sps_bot_save_token('max','fixture-token',$verify);
$cfg=static fn()=>sps_bot_max_forum_config();
$run=static fn($action)=>sps_max_forum_control($action,sps_max_forum_stamp(sps_bot_max_forum_config()),$api);
ck(!$cfg()['accept']&&$cfg()['bot_id']==='','initial disabled');
$subs=[['url'=>$endpoint,'update_types'=>['message_created']]];
ck($run('status')['registered']===null,'foreign endpoint is not reported as owned');
denied(fn()=>$run('connect'),'foreign endpoint cannot be taken over');
ck(!$cfg()['accept'],'refusal does not enable local receiver');
$subs=[];
ck($run('connect')['registered']===true&&$cfg()['accept'],'connect confirmed');
ck(sps_bot_max_forum_authorized($secret),'current secret authorized');
$stamp=sps_max_forum_stamp($cfg());$oldSecret=$secret;$count=count($calls);
$run('disable-local');
ck(count($calls)===$count&&!$cfg()['accept']&&$cfg()['bot_id']==='8','emergency disable retains ownership with no network');
ck(!sps_bot_max_forum_authorized($oldSecret),'old secret revoked');
denied(fn()=>sps_max_forum_control('connect',$stamp,$api),'stale form refused');
denied(fn()=>sps_bot_save_token('max','replacement',$verify),'token cannot change while subscription unresolved');
denied(fn()=>sps_bot_remove_token('max',static fn()=>null),'token cannot be removed while subscription unresolved');
$bot=9;denied(fn()=>$run('disconnect'),'different bot cannot delete owned subscription');$bot=8;
putenv('SPS_SITE_URL=https://changed.example.test');
denied(fn()=>$run('connect'),'changed site origin cannot orphan subscription');
putenv('SPS_SITE_URL=https://example.test');
$failure='post';denied(fn()=>$run('connect'),'uncertain connect preserves binding');
ck($cfg()['bot_id']==='8','ownership retained after ambiguous connect');
$failure=null;ck($run('connect')['registered']===true&&$secret!==$oldSecret,'explicit reconnect rotates revoked secret');
$failure='delete';denied(fn()=>$run('disconnect'),'uncertain delete refuses confirmation');
ck(!$cfg()['accept']&&$cfg()['bot_id']==='8','uncertain delete disables locally, retains binding');
$failure=null;ck($run('disconnect')['registered']===false&&$cfg()['bot_id']===''&&$cfg()['token_sha256']==='','confirmed delete releases ownership');
sps_bot_remove_token('max',static fn()=>null);ck(sps_bot_token('max')==='','token removable after confirmed remote absence');
echo "PASS: $n MAX receiver ownership and mocked API checks.\n";
