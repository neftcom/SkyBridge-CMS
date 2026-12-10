<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/diagnostics/format.php';
$n=0;function ck($v) {global $n;if (!$v) throw new LogicException('Diagnostics test '.($n+1));++$n;}
function rejected(callable $fn) {try {$fn();}catch(RuntimeException|InvalidArgumentException|JsonException $e){ck(true);return;}throw new LogicException('Expected rejection');}
$s=cms_diag_settings_format([]);
ck(!$s['enabled']&&!$s['ai']&&!$s['nvd']&&$s['interval']===60);
ck($s['db_optimize_load']===0.0&&!cms_diag_optimize_due($s,null,100));
ck(!cms_diag_due($s,null,100));
$s['enabled']=true;ck(cms_diag_due($s,null,100));
ck(!cms_diag_due($s,100,3699)&&cms_diag_due($s,100,3700));
ck(cms_diag_due($s,101,100));
$s['db_optimize_load']=0.5;$s['db_optimize_interval']=10;
ck(cms_diag_optimize_due($s,null,100)&&!cms_diag_optimize_due($s,100,699)&&cms_diag_optimize_due($s,100,700));
foreach([['enabled'=>'1'],['ai'=>1],['interval'=>0],['interval'=>PHP_INT_MAX],['revision'=>'bad'],['path'=>'/tmp'],['db_optimize_load'=>-1],['db_optimize_load'=>'0.5'],['db_optimize_interval'=>0],['db_optimize_load'=>INF]] as $bad)
    rejected(fn()=>cms_diag_settings_format($bad));
ck(cms_diag_log_counts("PHP Fatal error: secret\nPHP Warning: password\nPHP Notice: email\nPHP Deprecated: secret")===
    ['fatal'=>1,'warning'=>1,'notice'=>1,'deprecated'=>1]);
ck(cms_diag_log_counts("PHP Warning: partial\nPHP Fatal error: private",true)===['fatal'=>1,'warning'=>0,'notice'=>0,'deprecated'=>0]);
ck(cms_diag_version('8.4.24-build-secret')==='8.4.24'&&cms_diag_version('private')===null);
$f=['php_version'=>cms_diag_fact('ok','8.4.24-secret'),'php_error_sample'=>cms_diag_fact('warning',['fatal'=>0,'warning'=>2,'raw'=>'private-secret']),
    'disk_free_percent'=>cms_diag_fact('warning',5.5),'db_quick_check'=>cms_diag_fact('ok',true),
    'advisory_feed'=>cms_diag_fact('unavailable','private-secret'),'raw_log'=>cms_diag_fact('warning','private-secret')];
$msg=cms_diag_ai_messages($f,'private-secret');$body=$msg[1]['content'];$parsed=json_decode($body,true);
ck(!str_contains($body,'secret')&&!isset($parsed['facts']['raw_log'])&&!isset($parsed['facts']['php_error_sample']['value']['raw']));
ck($parsed['facts']['php_version']['value']==='8.4.24'&&$parsed['facts']['advisory_feed']['value']===[]);
ck($parsed['facts']['disk_free_percent']['value']===5.5&&$parsed['facts']['db_quick_check']['value']===true);
ck(cms_diag_issue_signature($f)===cms_diag_issue_signature(array_reverse($f,true)));
$f2=$f;$f2['disk_free_percent']['value']=8.0;ck(cms_diag_issue_signature($f)===cms_diag_issue_signature($f2));
$f2['disk_free_percent']['status']='error';ck(cms_diag_issue_signature($f)!==cms_diag_issue_signature($f2));
ck(cms_diag_ai_summary('{"summary":"Check the backup."}')==='Check the backup.');
foreach(['{}','{"summary":""}','{"summary":42}','{"summary":"ok","action":"run"}','invalid'] as $bad)
    rejected(fn()=>cms_diag_ai_summary($bad));
ck(str_starts_with(cms_diag_nvd_url('php','8.4.24'),'https://services.nvd.nist.gov/rest/json/cves/2.0?cpeName='));
rejected(fn()=>cms_diag_nvd_url('other','8.4.24'));
rejected(fn()=>cms_diag_nvd_url('php','8.4.24&secret'));
$nvd=cms_diag_nvd_parse(['startIndex'=>0,'totalResults'=>1,'vulnerabilities'=>[['cve'=>['id'=>'CVE-2025-1234','description'=>'secret']]]],'8.4.24');
ck($nvd===['state'=>'complete','version'=>'8.4.24','total'=>1,'ids'=>['CVE-2025-1234']]);
rejected(fn()=>cms_diag_nvd_parse(['startIndex'=>0,'totalResults'=>1,'vulnerabilities'=>[]],'8.4.24'));
rejected(fn()=>cms_diag_nvd_parse(['startIndex'=>0,'totalResults'=>1,'vulnerabilities'=>[['cve'=>['id'=>'secret']]]],'8.4.24'));
$f['advisory_feed']=cms_diag_fact('warning',['php'=>$nvd+['raw'=>'secret']]);
$msg=cms_diag_ai_messages($f,'cli');ck(str_contains($msg[1]['content'],'CVE-2025-1234')&&!str_contains($msg[1]['content'],'secret'));
$id=cms_diag_next_id(100,null);
ck($id==='19700101000140-0000000000000000');
ck(cms_diag_next_id(100,$id)==='19700101000140-0000000000000001');
ck(cms_diag_next_id(99,$id)==='19700101000140-0000000000000001');
ck(cms_diag_next_id(101,$id)==='19700101000141-0000000000000000');
ck(cms_diag_next_id(100,'19700101000140-00000000000000ff')==='19700101000140-0000000000000100');
rejected(fn()=>cms_diag_next_id(100,'19700101000140-ffffffffffffffff'));
$media=['files'=>3,'bytes'=>30,'referenced'=>1,'candidates'=>['PRIVATE_PATH','PRIVATE_PATH_2'],
    'duplicates'=>[['sha256'=>'PRIVATE_HASH','files'=>['PRIVATE_PATH','PRIVATE_PATH_2']]],'missing'=>[],'errors'=>[]];
$fact=cms_diag_media_audit_fact($media);
ck($fact['status']==='warning'&&$fact['value']['candidates']===2&&$fact['value']['duplicates']===1);
ck(!str_contains(json_encode($fact),'PRIVATE'));
$media['errors']=['PRIVATE_ERROR'];ck(cms_diag_media_audit_fact($media)['status']==='unavailable');
$media['errors']=[];$media['missing']=['PRIVATE_PATH'=>['PRIVATE_RECORD']];ck(cms_diag_media_audit_fact($media)['status']==='error');
$media['files']=4;ck(cms_diag_media_audit_fact($media)===cms_diag_fact('unavailable'));
$media['files']=3;$fact=cms_diag_media_audit_fact($media);$fact['value']['raw']='PRIVATE_PATH';
$input=['media_audit'=>$fact];$body=cms_diag_ai_messages($input,'web')[1]['content'];
ck(!str_contains($body,'PRIVATE')&&json_decode($body,true)['facts']['media_audit']['value']['missing']===1);
$input['media_audit']['value']['bytes']++;ck(cms_diag_issue_signature(['media_audit'=>$fact])!==cms_diag_issue_signature($input));
$input['media_audit']['value']['errors']=1;ck(json_decode(cms_diag_ai_messages($input,'web')[1]['content'],true)['facts']['media_audit']['status']==='unavailable');
ck(cms_diag_media_audit_counts(['files'=>0])===null);
echo "PASS: $n diagnostic policy and sanitized payload checks.\n";
