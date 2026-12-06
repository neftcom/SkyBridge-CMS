<?php
if(PHP_SAPI!=='cli') exit(2);
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-network-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
copy($source.'/data/layout.json',DR.'/data/layout.json');
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
require $source.'/system/network/profiles.php';
require_once $source.'/system/core/db.php';
$n=0;function ck(bool $b,string $label): void {global $n;if(!$b)throw new RuntimeException($label);++$n;}
function denied(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException $e){ck(true,'denied');return;}throw new RuntimeException('Expected denial');}
$db=cms_db();
$write=static function(string $action,array $post)use($db): void {
    cms_transaction($db,static fn(PDO $db)=>cms_network_write($db,$action,$post));
};
$base=cms_network_state();ck($base===cms_network_default_state(),'fresh default');
$write('profile-save',['revision'=>$base['revision'],'profile_id'=>'','label'=>'Route','mode'=>'socks5h','host'=>'127.0.0.1','port'=>'1080','proxy_user'=>'fixture','proxy_password'=>'secret','credential_action'=>'replace']);
$s=cms_network_state();$id=array_key_first($s['profiles']);
ck($s['profiles'][$id]['route']['password']==='secret','private durable record');
ck(!file_exists(sps_data_path('private/network/profiles.json')),'no second filesystem store');
$write('bind',['revision'=>$s['revision'],'target'=>'telegram','binding'=>$id]);
$old=cms_network_snapshot('telegram');ck($old['route']['mode']==='socks5h','live route');
ck(cms_network_snapshot('max')['route']['mode']==='environment','provider isolation');
$probe=cms_network_probe('telegram',static function($url,$method,$headers,$body,$policy)use($db,$old): array {
    ck(!$db->inTransaction()&&$url==='https://api.telegram.org/'&&$method==='HEAD'&&$body===null&&$headers===['Accept: */*']&&$policy['route']===$old['route'],'fixed token-free probe outside transaction');
    return ['http'=>405,'errno'=>0];
});
ck($probe['http']===405&&$probe['errno']===0&&!isset($probe['route'],$probe['body']),'only numeric diagnostics');
$rev=cms_network_state()['revision'];$write('bind',['revision'=>$rev,'target'=>'telegram','binding'=>'direct']);
denied(fn()=>cms_network_assert($old,'telegram'));
denied(fn()=>$write('bind',['revision'=>$rev,'target'=>'max','binding'=>$id]));
ck(cms_network_snapshot('telegram')['route']['mode']==='direct','current route persisted');
ck((int)cms_query($db,"SELECT count(*) FROM core_records WHERE space='private' AND record_key='network/profiles.json'")->fetchColumn()===1,'one core record');
echo "PASS: $n native network profile store checks.\n";
