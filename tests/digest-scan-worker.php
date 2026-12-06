<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require_once DR.'/modules/news-digest/actions.php';
require_once DR.'/modules/news-digest/scan-worker.php';
class Module {public static function enabled($id): bool {return $id==='news-digest';}}
if (($argv[1]??'')==='--bridge') {require __DIR__.'/sqlite-bridge.php';$db=new CmsFixturePDO();}
else {$db=cms_db_connect(':memory:');foreach(cms_core_base_sql() as $sql)$db->exec($sql);}
$log=tempnam(sys_get_temp_dir(),'digest-scan-log-');ini_set('error_log',$log);register_shutdown_function(static fn()=>unlink($log));
$n=0;function scan_ck(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
$one='https://example.test/one';$two='https://example.test/two';$three='https://example.test/three';$adapter='news-digest.scan';
$read=static function()use($db){$raw=null;return sps_digest_read($raw,$db);};
$write=static fn(callable $fn)=>sps_digest_change($fn,$db);
$write(static function(array &$s)use($one,$two,$three){$s['sources']=[$one,$two,$three];$s['source_types']=[$one=>'json',$two=>'json',$three=>'json'];$s['disabled_sources']=[$two];});
$start=$read();scan_ck($start['settings_epoch']!==''&&$start['scan_cycle']===null,'initial settings epoch');
$seen=[];$fetch=static function(string $url)use(&$seen,$db,$one): string {
    scan_ck(!$db->inTransaction(),'network outside writer');$seen[]=$url;
    if($url===$one) throw new RuntimeException('PRIVATE transport fixture');
    return '{"items":[]}';
};
$a=sps_digest_scan_poll($db,$fetch);$s=$read();
scan_ck($a['more']&&$a['result']['source_failures']===1&&$s['source_observations'][$one]['state']==='unavailable','failure stays visible and yields');
scan_ck(!str_contains(json_encode($s['source_observations']),'PRIVATE'),'no raw transport error persisted');
$b=sps_digest_scan_poll($db,$fetch);$s=$read();
scan_ck(!$b['more']&&$seen===[$one,$three]&&$b['result']['source_failures']===1&&$s['source_observations'][$three]['state']==='ok','disabled source skipped and healthy source runs');
scan_ck($s['source_observations'][$three]['found']===0&&$s['source_observations'][$three]['added']===0,'empty successful response is distinct from failure');
$old=$s['settings_epoch'];$stamp=sps_digest_scan_stamp($s,$one,'json');
$write(static function(array &$x)use($one){$x['disabled_sources'][]=$one;});
$write(static function(array &$x)use($two){$x['disabled_sources']=[$two];});
$s=$read();scan_ck($s['settings_epoch']!==$old&&sps_digest_scan_stamp($s,$one,'json')!==$stamp&&!sps_digest_scan_observation($s,$one)['current'],'ABA revokes stale source evidence');
// Revocation after I/O: a valid-looking late response must not apply.
$r=sps_digest_scan_poll($db,static function()use($write,$two,$one){$write(static function(array &$x)use($one){$x['disabled_sources'][]=$one;});$write(static function(array &$x)use($two){$x['disabled_sources']=[$two];});return '{"items":[]}';});
$s=$read();scan_ck($r['result']['source_failures']===1&&$s['scan_cycle']['pending']===null&&!sps_digest_scan_observation($s,$one)['current'],'late source response denied and receipt finalized');
// Pending claimed work after a crash: reconcile rather than replay the read.
$job=$write(static function(array &$s,PDO $db)use($one,$adapter){$cycle=sps_digest_scan_cycle($s,time());$next=sps_digest_scan_next_source($s,$cycle);$job=$next+['attempt'=>str_repeat('a',32),'started'=>sps_digest_scan_clock(),'reserved_at'=>time()-200];$cycle['pending']=$job;$s['scan_cycle']=$cycle;
    $scope=hash('sha256',$job['source']);cms_external_receipt_inside($db,$adapter,$scope,$job['attempt'],null,'started',time()-200);cms_core_external_claim_inside($db,cms_external_receipt_subject($adapter,$scope,$job['attempt']),null,time()-199);return $job;});
$r=sps_digest_scan_poll($db,static fn()=>throw new LogicException('interrupted source cannot replay'));
scan_ck($r['result']['source_failures']===1&&cms_external_attempt_phase($db,$adapter,hash('sha256',$job['source']),$job['attempt'])==='abandoned','claimed interruption reconciled');
scan_ck($read()['source_observations'][$job['source']]['state']==='interrupted','interrupted observation');
// A real newer manual observation blocks an older completion.
$s=$read();$now=sps_digest_scan_clock();$st=sps_digest_scan_stamp($s,$one,'json');sps_digest_record_scan($s,$one,'json',$st,$now,'ok',[]);
try {sps_digest_record_scan($s,$one,'json',$st,$now-1,'partial',[]);throw new LogicException('stale result accepted');}catch(RuntimeException $e){scan_ck(true,'out-of-order completion denied');}
scan_ck($db->query('PRAGMA foreign_key_check')->fetch()===false,'schema integrity');
scan_ck(preg_match('/^(?:\[[^\]\r\n]+\] )?CMS: digest source unavailable: RuntimeException\r?\n$/D',file_get_contents($log))===1,'only expected redacted transport warning');
echo "PASS: $n durable source scan, authorization, recovery and observation scenarios.\n";
