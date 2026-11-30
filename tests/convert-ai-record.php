<?php
// One-time development conversion, never part of the installed runtime.
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/ai/profiles.php';
function cms_ai_convert_development_record(array $old): array {
    if (array_diff(array_keys($old),['model','key','enabled','verified','profiles','active','grants','master_enabled','execution_epoch'])||
        !is_string($old['model']??null)||!is_string($old['key']??null)||!is_bool($old['enabled']??null)||
        !is_array($old['profiles']??[])) throw new RuntimeException('Unexpected development record. No conversion.');
    $entries=[];
    foreach($old['profiles']??[] as $id=>$p) {
        if (!is_string($id)||!preg_match('/^ai-[a-f0-9]{24}$/D',$id)||!is_array($p)) throw new RuntimeException('Invalid development profile.');
        unset($p['verified']);sps_ai_profile_connection($p);$entries[$id]=$p;
    }
    $former=null;
    if ($old['key']!=='') {
        $entry=['provider'=>'deepseek','model'=>$old['model'],'key'=>$old['key'],'enabled'=>$old['enabled']];
        sps_ai_profile_connection($entry);
        do {$former='ai-'.bin2hex(random_bytes(12));} while(isset($entries[$former]));
        $entries[$former]=$entry;
    }
    $active=$old['active']??'legacy';
    if ($active==='legacy') $active=$former??'none';
    if ($active!=='none'&&(!is_string($active)||!isset($entries[$active]))) throw new RuntimeException('Unknown former primary profile.');
    // Old grants cannot silently approve a new adapter or settings fingerprint.
    return ['schema'=>'sps.ai.connections','profiles'=>$entries,'active'=>$active,'master_enabled'=>false,'grants'=>[],
        'execution_epoch'=>bin2hex(random_bytes(16))];
}
if (realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__) return;
if ($argc!==3||$argv[2]!=='--apply'||($root=realpath($argv[1]))===false||!is_file($root.'/index.php')||!is_dir($root.'/data')) {
    fwrite(STDERR,"Usage: php tests/convert-ai-record.php /absolute/site-copy --apply\n");exit(2);
}
define('DR',$root);
try {
    $dir=sps_ai_settings_dir();require_once dirname(__DIR__).'/system/storage-atomic.php';
    $lock=sps_storage_lock($dir.'/write.lock',true);
    try {
        $path=$dir.'/connection.json';$backup=$dir.'/connection-before-unify.json';
        $raw=sps_record_read_bytes($path);$old=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        $new=cms_ai_convert_development_record($old);sps_ai_profile_state($new);
        sps_storage_write_batch([$backup=>$raw,$path=>json_encode($new,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)],[$backup=>null,$path=>$raw]);
        echo "Converted local profiles. Private original preserved. Verify and reapprove all destinations before enabling AI.\n";
    } finally {flock($lock,LOCK_UN);fclose($lock);}
} catch(Throwable $e) {fwrite(STDERR,"Conversion not confirmed; inspect protected storage. No credentials printed.\n");exit(1);}
