<?php
// The checked offer and an existing local installer have independent lifecycles.
require dirname(__DIR__).'/system/admin-release.php';
define('VERSION','0.1b.9-dev');
function cms_h($value): string {return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function cms_t(string $id): string {return $id;}
function sps_admin_csrf_input(): string {return '';}
function release_panel(bool $hasInstall,bool $writable,bool $completed,bool $showSteps,int $offeredBuild=107,bool $validWizard=true,?array $cleanup=null,bool $cleared=false): string {
    $build=106;$schema=38;$error='';$wizard=$hasInstall&&$validWizard;
    $offer=['version'=>'test','build'=>$offeredBuild,'changes'=>'Changes','bytes'=>16384,'sha256'=>str_repeat('f',64),'file'=>'SkyBridge-CMS-test-folder.zip'];
    ob_start();
    require dirname(__DIR__).'/templates/admin/update.php';
    return ob_get_clean();
}
function expect_panel(string $html,array $shown,array $absent): void {
    foreach ($shown as $text) if (!str_contains($html,$text)) throw new RuntimeException('Missing '.$text);
    foreach ($absent as $text) if (str_contains($html,$text)) throw new RuntimeException('Unexpected '.$text);
}
expect_panel(release_panel(true,false,true,false),['up_available','up_host_install','up_device_zip'],['<iframe','value="download"','up_current']);
expect_panel(release_panel(true,true,false,false),['up_folder_occupied','up_folder_open'],['<iframe','up_folder_done','up_device_zip']);
expect_panel(release_panel(true,true,false,true),['<iframe','action="/vid/update.php"'],['value="download"']);
expect_panel(release_panel(false,true,false,false),['up_available','value="download"'],['<iframe','up_device_zip']);
expect_panel(release_panel(true,true,false,false,107,false),['up_existing'],['<iframe','up_folder_open','value="download"']);
expect_panel(release_panel(false,true,false,false,106),['up_current'],['up_available','value="download"']);
expect_panel(release_panel(false,true,false,false,105),['up_channel_behind'],['up_available','value="download"']);
expect_panel(release_panel(true,true,true,false,107,true,['kind'=>'local','token'=>'abc']),['value="cleanup"','value="abc"'],['<iframe','up_folder_open']);
expect_panel(release_panel(false,false,false,false,107,true,['kind'=>'managed','token'=>'abc']),['value="cleanup"'],['up_cleanup_host']);
expect_panel(release_panel(true,false,true,false,107,true,['kind'=>'host','token'=>'abc']),['up_cleanup_host'],['value="cleanup"']);
expect_panel(release_panel(false,true,false,false,106,true,null,true),['up_folder_cleared'],['value="cleanup"']);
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
