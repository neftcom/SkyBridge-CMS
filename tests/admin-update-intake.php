<?php
if(PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-release-intake.php';
function ck($ok): void {if(!$ok) throw new LogicException('Update intake check failed.');}
function reject(callable $fn): void {try {$fn();}catch(Throwable $e){return;}throw new LogicException('Invalid intake accepted.');}
$dir=sys_get_temp_dir().'/cms-intake-'.bin2hex(random_bytes(6));mkdir($dir,0700);
$pin=str_repeat('a',64);$old=getenv('SKYBRIDGE_FOLDER_PACKAGE_SHA256');
$offer=['status'=>'candidate','source_commit'=>str_repeat('c',40),'build'=>20261209005,'version'=>'0.2a.3-dev','file'=>'SkyBridge-CMS-test-folder.zip','bytes'=>10,'sha256'=>$pin,'changes'=>'Fixture'];
try {
    putenv('SKYBRIDGE_FOLDER_PACKAGE_SHA256');ck(sps_release_folder_pin()===null&&!sps_release_folder_authorized($dir,$pin));
    putenv('SKYBRIDGE_FOLDER_PACKAGE_SHA256='.$pin);ck(sps_release_folder_authorized($dir,$pin));
    ck(!sps_release_folder_authorized($dir,str_repeat('b',64))&&!sps_release_folder_authorized($dir,[$pin]));
    touch($dir.'/.cms-update-agent');ck(!sps_release_folder_authorized($dir,$pin));unlink($dir.'/.cms-update-agent');
    symlink($dir.'/missing',$dir.'/.cms-update-agent');ck(!sps_release_folder_authorized($dir,$pin));unlink($dir.'/.cms-update-agent');
    ck(sps_release_candidate_offer(json_encode($offer))===$offer);
    $patch=['kind'=>'file-patch','schema'=>69,'base_build'=>20261209004,'base_sha256'=>str_repeat('b',64)];
    $typed=array_replace($offer,['transition'=>$patch]);
    ck(sps_release_offer(json_encode($typed))===$typed);
    ck(sps_release_transition_compatible($typed,20261209004,69));
    ck(!sps_release_transition_compatible($typed,20261209003,69)&&!sps_release_transition_compatible($typed,20261209004,68));
    $database=array_replace($offer,['transition'=>['kind'=>'database-update','schema'=>70,'base_schema'=>69]]);
    ck(sps_release_offer(json_encode($database))===$database);
    ck(sps_release_transition_compatible($database,20261209004,69));
    ck(!sps_release_transition_compatible($database,20261209004,68)&&!sps_release_transition_compatible($database,20261209004,71));
    reject(fn()=>sps_release_candidate_offer(json_encode($typed)));
    reject(fn()=>sps_release_download($dir,$typed));
    foreach([null,[],['kind'=>'file-patch','schema'=>69],array_replace($patch,['base_build'=>20261209005]),
        array_replace($patch,['base_sha256'=>'bad']),['kind'=>'database-update','schema'=>false],['kind'=>'database-update','schema'=>69],['kind'=>'database-update','schema'=>69,'base_schema'=>70]] as $bad)
        reject(fn()=>sps_release_offer(json_encode(array_replace($offer,['transition'=>$bad]))));
    touch($dir.'/.cms-update-fence');ck(!sps_release_folder_authorized($dir,$pin));unlink($dir.'/.cms-update-fence');
    symlink($dir.'/missing',$dir.'/.cms-update-fence');ck(!sps_release_folder_authorized($dir,$pin));unlink($dir.'/.cms-update-fence');
    foreach(['status'=>'release','source_commit'=>'bad','bytes'=>SPS_FOLDER_UPLOAD_LIMIT+1,'file'=>'../evil.zip'] as $key=>$value)
        reject(fn()=>sps_release_candidate_offer(json_encode(array_replace($offer,[$key=>$value]))));
    reject(fn()=>sps_release_download_candidate($dir,$offer,20261209006));
    reject(fn()=>sps_release_receive_folder($dir,['error'=>UPLOAD_ERR_NO_FILE],20261209004));
} finally {putenv($old===false?'SKYBRIDGE_FOLDER_PACKAGE_SHA256':'SKYBRIDGE_FOLDER_PACKAGE_SHA256='.$old);rmdir($dir);}
echo "PASS: candidate metadata, independent folder pin, agent exclusion and stale choices.\n";
