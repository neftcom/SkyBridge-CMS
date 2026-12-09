<?php
// The checked offer and an existing local installer have independent lifecycles.
require dirname(__DIR__).'/system/admin-release.php';
require dirname(__DIR__).'/system/update-agent.php';
define('VERSION','0.1b.9-dev');
function cms_h($value): string {return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function cms_t(string $id): string {return $id;}
function sps_admin_csrf_input(): string {return '';}
function release_panel(bool $hasInstall,bool $writable,bool $completed,bool $showSteps,int $offeredBuild=20261207107,bool $validWizard=true,?array $cleanup=null,bool $cleared=false,?string $phase=null,bool $verified=true,?array $transition=null): string {
    $build=20261207106;$schema=38;$error='';$wizard=$hasInstall&&$validWizard;
    $agentRegistered=$phase!==null;$agentVerified=$verified;$agentStatus=$agentRegistered?sps_agent_normalize_status(['phase'=>$phase,'build'=>20261207107]):null;
    $offer=['version'=>'test','build'=>$offeredBuild,'changes'=>'Changes','bytes'=>16384,'sha256'=>str_repeat('f',64),'file'=>'SkyBridge-CMS-test-folder.zip'];
    if ($transition!==null) $offer['transition']=$transition;
    ob_start();
    require dirname(__DIR__).'/templates/admin/update.php';
    $html=ob_get_clean();
    if (str_contains($html,'class="menu_page"')||str_contains($html,'href="/vid/"')||str_contains($html,'href="/"')) throw new RuntimeException('Duplicate overview/site navigation');
    return $html;
}
function expect_panel(string $html,array $shown,array $absent): void {
    foreach ($shown as $text) if (!str_contains($html,$text)) throw new RuntimeException('Missing '.$text);
    foreach ($absent as $text) if (str_contains($html,$text)) throw new RuntimeException('Unexpected '.$text);
}
expect_panel(release_panel(true,false,true,false),['up_available','up_host_install','up_device_zip'],['<iframe','value="download"','up_current']);
expect_panel(release_panel(true,true,false,false),['up_folder_occupied','up_folder_open'],['<iframe','up_folder_done','up_device_zip']);
expect_panel(release_panel(true,true,false,true),['<iframe','action="/vid/update.php"'],['value="download"']);
expect_panel(release_panel(false,true,false,false),['up_available','value="download"'],['<iframe','up_device_zip']);
expect_panel(release_panel(true,true,false,false,20261207107,false),['up_existing'],['<iframe','up_folder_open','value="download"']);
expect_panel(release_panel(false,true,false,false,20261207106),['up_current'],['up_available','value="download"']);
expect_panel(release_panel(false,true,false,false,20261207105),['up_channel_behind'],['up_available','value="download"']);
expect_panel(release_panel(true,true,true,false,20261207107,true,['kind'=>'local','token'=>'abc']),['value="cleanup"','value="abc"'],['<iframe','up_folder_open']);
expect_panel(release_panel(false,false,false,false,20261207107,true,['kind'=>'managed','token'=>'abc']),['value="cleanup"'],['up_cleanup_host']);
expect_panel(release_panel(true,false,true,false,20261207107,true,['kind'=>'host','token'=>'abc']),['up_cleanup_host'],['value="cleanup"']);
expect_panel(release_panel(false,true,false,false,20261207106,true,null,true),['up_folder_cleared'],['value="cleanup"']);
expect_panel(release_panel(true,false,false,true,20261207107,true,['kind'=>'local','token'=>'abc'],false,'idle'),['data-agent-apply','value="apply_agent"','name="password"','name="build" value="20261207107"','up_agent_signed'],['<iframe','value="download"','up_device_zip','value="cleanup"','up_host_install']);
expect_panel(release_panel(false,false,false,false,20261207107,true,null,false,'queued'),['mt_queued','data-update-agent','disabled'],['value="apply_agent"','up_device_zip']);
expect_panel(release_panel(false,false,false,false,20261207107,true,null,false,'offline'),['up_agent_offline','disabled'],['value="apply_agent"','up_device_zip']);
expect_panel(release_panel(false,false,false,false,20261207107,true,null,false,'recovery_required'),['up_agent_recovery','disabled'],['value="apply_agent"']);
expect_panel(release_panel(false,false,false,false,20261207107,true,null,false,'idle',false),['up_agent_ready'],['value="apply_agent"']);
foreach(['queued','preparing','quiescing','backup','switching','migrating','starting','committed','reverting','restored'] as $phase)
    if (!sps_agent_normalize_status(['phase'=>$phase,'build'=>20261207107])['busy']) throw new RuntimeException('Phase not busy: '.$phase);
foreach(['idle','accepted','rolled_back','failed','recovery_required','offline'] as $phase)
    if (sps_agent_normalize_status(['phase'=>$phase,'build'=>20261207107])['busy']) throw new RuntimeException('Terminal phase busy: '.$phase);
if (sps_agent_normalize_status(['phase'=>'<script>','build'=>'20261207107'])!==['phase'=>'offline','build'=>0,'label'=>'up_agent_offline','busy'=>false]) throw new RuntimeException('Unsafe status');
try {sps_agent_apply('/unregistered',['build'=>20261207107,'sha256'=>str_repeat('f',64)],'20261207106',str_repeat('f',64));throw new LogicException('Stale request accepted');}
catch(RuntimeException $e) {if ($e->getMessage()!=='mt_stale') throw $e;}
expect_panel(release_panel(false,true,false,false,2026120799),['up_channel_behind'],['up_available','value="download"']);
expect_panel(release_panel(false,true,false,false,2026120801),['up_available'],['up_channel_behind','up_current']);
$patch=['kind'=>'file-patch','schema'=>38,'base_build'=>20261207106,'base_sha256'=>str_repeat('a',64)];
expect_panel(release_panel(false,false,false,false,20261207107,true,null,false,'idle',true,$patch),['data-update-kind="file-patch"','up_kind_file_patch','value="apply_agent"'],['up_patch_incompatible']);
expect_panel(release_panel(false,false,false,false,20261207107,true,null,false,'idle',true,array_replace($patch,['base_build'=>20261207105])),['up_patch_incompatible'],['value="apply_agent"']);
expect_panel(release_panel(false,false,false,false,20261207107,true,null,false,'idle',true,['kind'=>'database-update','schema'=>39,'base_schema'=>38]),['up_kind_database_update','value="apply_agent"'],[]);
expect_panel(release_panel(false,true,false,false,20261207107,true,null,false,null,false,$patch),['up_typed_requires_agent'],['value="download"','data-update-kind="file-patch"']);
expect_panel(release_panel(false,false,false,false,20261207107,true,null,false,'idle',true,['kind'=>'database-update','schema'=>39,'base_schema'=>39]),['up_agent_rejected'],['value="apply_agent"']);
echo "PASS: package type presentation, baseline mismatch and protected-only application.\n";
echo "PASS: five protected-panel scenarios, status validation, stale choice rejection.\n";
echo "PASS: update offer, local wizard, hosting permissions and explicit opening.\n";

$dir=sys_get_temp_dir().'/cms-update-test-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
try {
    $payload=str_repeat('verified bundle',8192);
    $offer=['file'=>'bundle.zip','bytes'=>strlen($payload),'sha256'=>hash('sha256',$payload)];
    foreach (['complete'=>$payload,'short'=>substr($payload,0,-1),'large'=>$payload.'X','changed'=>strrev($payload)] as $case=>$received) {
        $path=$dir.'/'.$case;
        $fetch=static function($name,$limit,$write) use($offer,$received) {
            if ($name!==$offer['file']||$limit!==$offer['bytes']) throw new LogicException('Wrong release request.');
            foreach(str_split($received,4093) as $chunk) $write($chunk);
        };
        try {
            sps_release_save_archive($path,$offer,$fetch);
            if ($case!=='complete'||file_get_contents($path)!==$payload) throw new LogicException('Wrong archive accepted.');
        } catch(RuntimeException $e) {
            if ($case==='complete'||$e->getMessage()!=='up_offline') throw $e;
        }
    }
} finally {foreach(glob($dir.'/*') as $path) unlink($path);rmdir($dir);}
echo "PASS: streamed release size and digest across chunk boundaries.\n";
