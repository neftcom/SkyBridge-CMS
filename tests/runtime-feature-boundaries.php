<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require $root.'/system/runtime-check.php';
require $root.'/system/editor-html.php';
require $root.'/system/admin-release.php';
require $root.'/system/core/module-attach.php';
require $root.'/modules/indexnow/client.php';
define('SPS_FOLDER_PACKAGE',str_repeat('a',64));
require $root.'/install/folder.php';
$count=0;
function boundary_check(bool $ok,string $name): void {global $count;if (!$ok) throw new LogicException($name);++$count;}
function boundary_reject(callable $run,string $message): void {
    try {$run();throw new LogicException('Expected rejection');}
    catch(RuntimeException $e) {boundary_check(str_contains($e->getMessage(),$message),'Controlled rejection: '.$message);}
}
$dir=sys_get_temp_dir().'/cms-runtime-boundary-'.bin2hex(random_bytes(12));
mkdir($dir,0700);mkdir($dir.'/backup',0700);
try {
    // Rollback only reads verified saved bytes, not the incoming ZIP. Works
    // even on a minimal runtime without the ZIP extension.
    $old='old source';$new='new source';$file='sample.php';
    file_put_contents($dir.'/'.$file,$new);file_put_contents($dir.'/backup/'.hash('sha256',$file),$old);
    $changes=[$file=>['old'=>hash('sha256',$old),'new'=>hash('sha256',$new),'mode'=>0600]];
    folder_overlay($dir,$dir.'/backup',$changes,true);
    boundary_check(file_get_contents($dir.'/'.$file)===$old,'Rollback restored bytes without archive');
    folder_overlay($dir,$dir.'/backup',$changes,true);
    boundary_check(file_get_contents($dir.'/'.$file)===$old,'Idempotent rollback');
    file_put_contents($dir.'/'.$file,'unexpected');
    try {folder_overlay($dir,$dir.'/backup',$changes,true);throw new LogicException('Conflict accepted');}
    catch(DomainException $e) {boundary_check(file_get_contents($dir.'/'.$file)==='unexpected','Conflict leaves bytes unchanged');}
    if (!class_exists('ZipArchive')) {
        boundary_reject(static fn()=>folder_overlay($dir,$dir.'/backup',$changes),'zip_required');
        boundary_reject(static fn()=>sps_release_unpack($dir,$dir.'/none.zip',$dir.'/stage'),'archives');
        mkdir($dir.'/stage',0700);
        boundary_reject(static fn()=>cms_module_zip_unpack($dir.'/none.zip',[],$dir.'/stage'),'archives');
        boundary_check(scandir($dir.'/stage')===['.','..']&&file_get_contents($dir.'/'.$file)==='unexpected','Missing ZIP leaves filesystem unchanged');
        rmdir($dir.'/stage');
    }
    if (sps_runtime_feature_missing('transport')) {
        boundary_reject(static fn()=>sps_release_fetch('channel.json',10,static fn()=>throw new LogicException('Unexpected network callback')),'transport');
        boundary_reject(static fn()=>sps_release_download($dir,[]),'transport');
    }
    foreach([[true,200,true],[true,202,true],[true,301,false],[true,400,false],[false,200,false]] as [$ok,$status,$expected]) {
        $result=sps_indexnow_submit('https://example.test/a?x=1&y=2','fixture-key',static function(string $endpoint) use($ok,$status): array {
            boundary_check($endpoint==='https://api.indexnow.org/indexnow?url=https%3A%2F%2Fexample.test%2Fa%3Fx%3D1%26y%3D2&key=fixture-key','IndexNow URL remains encoded data at fixed endpoint');
            return [$ok,$status];
        });
        boundary_check($result===$expected,'IndexNow response semantics');
    }
    try {sps_indexnow_request('https://example.test/indexnow');throw new LogicException('Foreign endpoint accepted');}
    catch(InvalidArgumentException $e) {boundary_check(true,'Foreign IndexNow endpoint rejected before transport');}
    if (sps_runtime_feature_missing('transport')) boundary_reject(static fn()=>sps_indexnow_submit('https://example.test/','fixture-key'),'transport');
    // HTML validation may be unavailable, but must never become an accept-all
    // fallback or permit active markup when DOM is installed.
    boundary_reject(static fn()=>sps_editor_html_validate('<script>alert(1)</script>'),class_exists('DOMDocument')?'HTML':'DOM');
    if (!class_exists('DOMDocument')) boundary_reject(static fn()=>sps_editor_html_validate('<p>Safe text</p>'),'DOM');
    else {sps_editor_html_validate('<p>Safe text</p>');boundary_check(true,'Safe HTML accepted with validator');}
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($dir);
}
echo "PASS: $count runtime feature boundary checks\n";
