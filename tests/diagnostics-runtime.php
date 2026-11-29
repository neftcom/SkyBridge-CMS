<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$tmp=sys_get_temp_dir().'/cms-diag-runtime-'.bin2hex(random_bytes(8));
define('DR',$tmp.'/data/site');mkdir(DR.'/data',0700,true);
register_shutdown_function(static function() use($tmp) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir($tmp);
});
require $source.'/system/core/diagnostics/monitor.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|DomainException|JsonException $e){ck(true,'rejected');return;}throw new LogicException('Expected rejection');}
$default=cms_diag_settings();ck(!$default['enabled']&&!$default['ai']&&!$default['nvd'],'disabled by default');
ck(cms_diag_run()===null,'disabled scheduler');
ck(!is_dir(sps_data_path('private/diagnostics')),'disabled scheduler leaves no state');
$fixture=$tmp.'/synthetic-errors.log';file_put_contents($fixture,"[test] PHP Warning: SAMPLE_SECRET_1\n[test] PHP Fatal error: SAMPLE_SECRET_2\n");ini_set('error_log',$fixture);
$initial=cms_diag_run(true);ck(is_array($initial)&&$initial['scope']==='cli','manual collection');
ck($initial['facts']['php_error_sample']['value']===['fatal'=>1,'warning'=>1,'notice'=>0,'deprecated'=>0],'synthetic log counts');
ck($initial['facts']['db_quick_check']['status']==='warning'&&!cms_db_exists(),'missing database not initialized');
ck($initial['facts']['advisory_feed']['status']==='unavailable','disabled advisory query');
ck($initial['ai_status']==='disabled'&&$initial['ai_summary']===null,'no AI or network request');
$ids=cms_diag_history_ids();ck(count($ids)===1,'manual snapshot persisted');
$snapshot=cms_diag_snapshot($ids[0]);ck(json_encode($snapshot)===json_encode($initial),'snapshot readback');
$path=cms_diag_path('snapshot-'.$ids[0].'.json');ck((fileperms($path)&0077)===0,'snapshot private permissions');
ck(!str_contains(file_get_contents($path),'SAMPLE_SECRET'),'raw log absent from snapshot');
ck(!str_contains(cms_diag_ai_messages($snapshot['facts'],'cli')[1]['content'],'SAMPLE_SECRET'),'raw log absent from AI payload');
cms_diag_save(['enabled'=>'1','interval'=>'60','revision'=>$default['revision']]);$cfg=cms_diag_settings();
ck($cfg['enabled']&&$cfg['interval']===60,'settings persisted');
reject(fn()=>cms_diag_save(['enabled'=>'0','interval'=>'60','revision'=>$default['revision']]));
reject(fn()=>cms_diag_save(['enabled'=>'1','interval'=>'0','revision'=>$cfg['revision']]));
reject(fn()=>cms_diag_save(['enabled'=>'1','interval'=>'60','nvd'=>'yes','revision'=>$cfg['revision']]));
ck(cms_diag_settings()===$cfg,'failed changes preserve state');
ck(cms_diag_run()===null,'scheduler respects interval');
file_put_contents($fixture,"[test] PHP Notice: SAMPLE_SECRET_3\n");
$next=cms_diag_run(true);$ids=cms_diag_history_ids();
ck(count($ids)===2&&json_encode(cms_diag_snapshot($ids[0]))===json_encode($next),'manual check newest in history');
ck($next['facts']['php_error_sample']['value']['notice']===1,'changed log measured');
cms_diag_save(['enabled'=>'1','ai'=>'1','interval'=>'60','revision'=>$cfg['revision']]);$cfg=cms_diag_settings();
$denied=cms_diag_run(true);ck($denied['ai_status']==='not-authorized'&&$denied['ai_summary']===null,'AI enabled but missing grant');
ck($denied['facts']['php_error_sample']['value']['notice']===1,'local evidence retained after denied AI');
$called=0;$mock=static function(string $url)use(&$called):array {
    ++$called;if (!str_starts_with($url,'https://services.nvd.nist.gov/rest/json/cves/2.0?')) throw new LogicException('Unexpected URL');
    return ['startIndex'=>0,'totalResults'=>1,'vulnerabilities'=>[['cve'=>['id'=>'CVE-2025-1234','description'=>'SAMPLE_SECRET_4']]]];
};
$facts=['php_version'=>cms_diag_fact('ok','8.4.24'),'sqlite_version'=>cms_diag_fact('unavailable')];
$r=cms_diag_nvd_check($facts,$mock);
ck($called===1&&$r['status']==='warning'&&$r['value']['php']['ids']===['CVE-2025-1234'],'mock NVD match');
ck($r['value']['sqlite']['state']==='unavailable','unknown coverage retained');
ck(!str_contains(json_encode($r),'SAMPLE_SECRET'),'raw advisory fields excluded');
ck(cms_diag_nvd_check($facts,$mock)===$r&&$called===1,'positive response cached');
$facts['php_version']['value']='8.4.25';
$failed=cms_diag_nvd_check($facts,static function($url)use(&$called){++$called;throw new RuntimeException('Mock outage');});
ck($called===2&&$failed['status']==='unavailable','network failure not healthy');
ck(cms_diag_nvd_check($facts,$mock)===$failed&&$called===2,'outage cached');
$facts['php_version']['value']='8.4.26';
$partial=cms_diag_nvd_check($facts,static function($url)use(&$called){++$called;$rows=[];for($i=1000;$i<1050;++$i)$rows[]=['cve'=>['id'=>'CVE-2025-'.$i]];return ['startIndex'=>0,'totalResults'=>51,'vulnerabilities'=>$rows];});
ck($partial['status']==='warning'&&$partial['value']['php']['state']==='partial'&&$partial['value']['php']['total']===51&&count($partial['value']['php']['ids'])===50,'partial coverage explicit');
$facts['php_version']['value']='8.4.27';
$bad=cms_diag_nvd_check($facts,static fn($url)=>['startIndex'=>0,'totalResults'=>1,'vulnerabilities'=>[]]);
ck($bad['status']==='unavailable','malformed response fails closed');
cms_diag_save(['enabled'=>'0','interval'=>'60','revision'=>$cfg['revision']]);ck(cms_diag_run()===null,'scheduler disabled again');
$before=cms_diag_history_ids();reject(fn()=>cms_diag_snapshot('../settings'));
$link=cms_diag_path('snapshot-20990101000000-0000000000000000.json');symlink($fixture,$link);
reject(fn()=>cms_diag_history_ids());unlink($link);ck(cms_diag_history_ids()===$before,'linked snapshot rejected without losing history');
$settings=cms_diag_path('settings.json');$bytes=file_get_contents($settings);unlink($settings);symlink($fixture,$settings);
reject(fn()=>cms_diag_settings());unlink($settings);file_put_contents($settings,$bytes);chmod($settings,0600);
ck(cms_diag_history_ids()===$before&&!cms_diag_settings()['enabled'],'linked settings rejected, history unchanged');
echo "PASS: $n runtime diagnostic scenarios (real filesystem and synthetic log; mock NVD; no live AI).\n";
