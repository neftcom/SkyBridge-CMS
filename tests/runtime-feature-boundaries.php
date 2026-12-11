<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require $root.'/system/runtime-check.php';
require $root.'/system/editor-html.php';
require $root.'/system/admin-release.php';
require $root.'/system/core/module-attach.php';
require $root.'/modules/sitemap/providers.php';
require_once $root.'/system/core/interactive-placement.php';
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
    $indexnowKey=str_repeat('a',32);
    foreach([[true,200,'accepted'],[true,202,'accepted'],[true,301,'unknown'],[true,400,'rejected'],[false,200,'unknown'],[true,429,'quota']] as [$ok,$status,$expected]) {
        $result=mod_sitemap__execute('indexnow','https://example.test','',['key'=>$indexnowKey],'notify',static function(string $endpoint,string $method,array $headers,?string $body) use($ok,$status,$indexnowKey): array {
            $parts=parse_url($endpoint);parse_str($parts['query'],$q);
            boundary_check($parts['host']==='api.indexnow.org'&&$parts['path']==='/indexnow'&&$method==='GET'&&$body===null&&$q===['url'=>'https://example.test/a?x=1&y=2','key'=>$indexnowKey,'keyLocation'=>'https://example.test/'.$indexnowKey.'.txt'],'IndexNow URL remains encoded data at fixed endpoint');
            return ['ok'=>$ok,'http'=>$status];
        },'https://example.test/a?x=1&y=2');
        boundary_check($result['state']===$expected,'IndexNow response semantics');
    }
    try {mod_sitemap__execute('indexnow','https://example.test','',['key'=>$indexnowKey],'notify',null,'https://foreign.example/');throw new LogicException('Foreign URL accepted');}
    catch(InvalidArgumentException $e) {boundary_check(true,'Foreign URL rejected before transport');}
    if (sps_runtime_feature_missing('transport')) boundary_check(mod_sitemap__execute('indexnow','https://example.test','',['key'=>$indexnowKey],'notify',null,'https://example.test/')['state']==='unknown','missing transport fails closed');
    // Every chart/interpretation/AI grant combination must retain the same
    // fail-closed authorization hierarchy.
    foreach([false,true] as $chart) foreach([false,true] as $interpret) foreach([false,true] as $explain) {
        $rights=['allowed'=>compact('chart','interpret','explain')];
        foreach(['chart'=>$chart,'rules'=>$chart&&$interpret,'ai'=>$chart&&$interpret&&$explain,'unknown'=>false] as $mode=>$expected) {
            boundary_check(cms_interactive_reading_allowed($rights,$mode)===$expected,'Common reading mode');
        }
    }
    foreach([[],['allowed'=>null],['allowed'=>['chart'=>1]],['allowed'=>['chart'=>true,'interpret'=>'yes']]] as $rights)
        boundary_check(!cms_interactive_reading_allowed($rights,'ai'),'Malformed grants fail closed');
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
