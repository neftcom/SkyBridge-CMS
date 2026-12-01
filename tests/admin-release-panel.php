<?php
// The checked offer and an existing local installer have independent lifecycles.
require dirname(__DIR__).'/system/admin-release.php';
define('VERSION','0.1b.9-dev');
function cms_h($value): string {return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function cms_t(string $id): string {return $id;}
function sps_admin_csrf_input(): string {return '';}
function release_panel(bool $hasInstall,bool $writable,bool $completed,bool $showSteps,int $offeredBuild=107,bool $validWizard=true): string {
    $build=106;$schema=38;$error='';$cleanupPending=false;$wizard=$hasInstall&&$validWizard;
    $offer=['version'=>'test','build'=>$offeredBuild,'changes'=>'Changes','sha256'=>str_repeat('f',64),'file'=>'SkyBridge-CMS-test-folder.zip'];
    ob_start();
    require dirname(__DIR__).'/templates/admin/update.php';
    return ob_get_clean();
}
function expect_panel(string $html,array $shown,array $absent): void {
    foreach ($shown as $text) if (!str_contains($html,$text)) throw new RuntimeException('Missing '.$text);
    foreach ($absent as $text) if (str_contains($html,$text)) throw new RuntimeException('Unexpected '.$text);
}
expect_panel(release_panel(true,false,true,false),['up_available','up_folder_done','up_host_install','up_device_zip','?steps=1#steps'],['<iframe','value="download"','up_current']);
expect_panel(release_panel(true,true,false,false),['up_folder_occupied','up_folder_open'],['<iframe','up_folder_done','up_device_zip']);
expect_panel(release_panel(true,true,false,true),['<iframe','action="/vid/update.php"'],['value="download"']);
expect_panel(release_panel(false,true,false,false),['up_available','value="download"'],['<iframe','up_device_zip']);
expect_panel(release_panel(true,true,false,false,107,false),['up_existing'],['<iframe','up_folder_open','value="download"']);
expect_panel(release_panel(false,true,false,false,106),['up_current'],['up_available','value="download"']);
expect_panel(release_panel(false,true,false,false,105),['up_channel_behind'],['up_available','value="download"']);
echo "PASS: update offer, local wizard, hosting permissions and explicit opening.\n";
