<?php
if(PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/admin-release-intake.php';
require dirname(__DIR__).'/system/admin-candidate-host.php';
function ck($ok):void {if(!$ok)throw new LogicException('Candidate host assertion failed');}
$o=['status'=>'candidate','source_commit'=>str_repeat('c',40),'build'=>20261209021,'version'=>'0.2a.3-dev',
    'file'=>'SkyBridge-CMS-0.2a.3-dev.20261209021-folder.zip','bytes'=>10,'sha256'=>str_repeat('a',64),'changes'=>'Fixture'];
foreach(['available','prepared','applying','accepted','failed','recovery_required'] as $phase)
    ck(sps_candidate_host_model(['phase'=>$phase,'offer'=>$o])['phase']===$phase);
ck(sps_candidate_host_model(['phase'=>'prepared'])['phase']==='offline');
ck(sps_candidate_host_model(['phase'=>'<script>','offer'=>$o])['phase']==='offline');
$site=sys_get_temp_dir().'/candidate-host-'.bin2hex(random_bytes(6));mkdir($site,0700);
try {
    foreach(['.cms-update-agent','.cms-update-fence'] as $marker) {
        symlink($site.'/missing',$site.'/'.$marker);
        ck(!sps_candidate_host_enabled($site));unlink($site.'/'.$marker);
    }
    foreach([['prepare','prepared'],['apply','available'],['apply','applying']] as [$op,$phase]) {
        try {sps_candidate_host_action($site,sps_candidate_host_model(['phase'=>$phase,'offer'=>$o]),$op,(string)$o['build'],$o['sha256']);
            throw new LogicException('Unapproved phase accepted');}
        catch(RuntimeException $e) {ck($e->getMessage()==='mt_stale');}
    }
} finally {rmdir($site);}
echo "PASS: host candidate phase validation and signed-agent exclusion.\n";
