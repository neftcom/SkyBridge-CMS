<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$root=sys_get_temp_dir().'/sps-event-history-'.bin2hex(random_bytes(8));
define('DR',$root);
require dirname(__DIR__).'/system/classes/System.dat';
require dirname(__DIR__).'/modules/events/save.php';
$count=0;
function check_event($ok,string $label) {global $count;if (!$ok) throw new LogicException($label);++$count;}
function reject_event(callable $call) {try {$call();} catch (RuntimeException|InvalidArgumentException $error) {check_event(true,'Rejected invalid operation');return;}throw new LogicException('Invalid operation accepted');}
function clean_event($dir) {foreach(new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) {if($f->isDir()&&!$f->isLink())clean_event($f->getPathname());else unlink($f->getPathname());}rmdir($dir);}
mkdir($root,0700);mkdir($root.'/data/modules/events',0700,true);
mkdir($root.'/data/pages');
file_put_contents($root.'/data/pages/list.dat','["events","other"]');
foreach (['events'=>'events','other'=>'no/module'] as $page=>$module) {
    file_put_contents($root.'/data/pages/cfg_'.$page.'.dat','Title<||>Title<||><||><||>1<||>'.$module.'<||>0<||>def/template<||>1');
    file_put_contents($root.'/data/pages/page_'.$page.'.dat','<a href="/events/first#date">Event</a>');
}
$dir=sps_module_data('events');$original=sps_event_record_encode(['name_event'=>'Old $ value \\ &quot;x&quot;','data_event'=>'01.02.2027','last_edit_date'=>'100']);
file_put_contents($dir.'/list.dat',"first\n");file_put_contents($dir.'/cfg_first.dat',$original);file_put_contents($dir.'/content_first.dat','<p>Original</p>');
try {
    check_event(sps_event_record_decode($original)['name_event']==='Old $ value \\ &quot;x&quot;','Literal metadata roundtrip');
    $current=sps_history_current('events','first');check_event($current['history']===null,'Legacy history absent');
    sps_event_save('first','first',sps_event_record_stamp($original,200),'<p>Original</p>');
    check_event(file_get_contents($dir.'/cfg_first.dat')===$original,'No-op preserves exact bytes');
    $next=sps_event_record_encode(['name_event'=>'Changed','data_event'=>'02.02.2027']);
    sps_event_save('first','second',$next,'<p>Original</p>');
    check_event(file_get_contents($root.'/data/pages/page_other.dat')==='<a href="/events/second#date">Event</a>','Event link updated');
    $live=sps_history_current('events','second');$history=$live['history'];
    $versions=sps_history_versions($history);check_event(count($versions)===1,'Metadata and rename captured');
    check_event(!file_exists($dir.'/cfg_first.dat') && !file_exists($dir.'/content_first.dat'),'Old record cleaned');
    $version=basename($versions[0],'.dat');$saved=sps_history_load($live,$version);
    check_event($saved['row']===$original && $saved['article']['source_html']==='<p>Original</p>','Original snapshot bytes');
    reject_event(fn()=>sps_history_restore('events','second',$live,$version,'stale'));
    sps_history_restore('events','second',$live,$version,$live['revision']);
    $restored=sps_history_current('events','second');
    check_event(sps_event_record_decode($restored['row'])['name_event']===sps_event_record_decode($original)['name_event'],'Restored fields');
    check_event($restored['history']===$history && count(sps_history_versions($history))===2,'Restore retains history and saves current');
    check_event($restored['revision']!==$live['revision'],'Restored revision changed');
    reject_event(fn()=>sps_history_restore('events','second',$live,$version,$live['revision']));
    $before=file_get_contents($dir.'/cfg_second.dat');
    file_put_contents($dir.'/content_orphan.dat','occupied');
    reject_event(fn()=>sps_event_save('second','orphan',$next,'<p>Original</p>'));
    check_event(file_get_contents($dir.'/cfg_second.dat')===$before && file_get_contents($dir.'/content_orphan.dat')==='occupied','Target collision safe');
    reject_event(fn()=>sps_event_save('second','../outside',$next,'<p>Original</p>'));
    reject_event(fn()=>sps_event_save('second','second',sps_event_history_attach($next,str_repeat('a',32)),'<p>Original</p>'));
    for ($i=0;$i<22;$i++) sps_event_save('second','second',sps_event_record_encode(['name_event'=>'Version '.$i]),'<p>Original</p>');
    check_event(count(sps_history_versions($history))===20,'Retention matches other publications');
    $before=file_get_contents($dir.'/cfg_second.dat');
    reject_event(fn()=>sps_storage_write_batch([$dir.'/cfg_second.dat'=>'bad',$dir.'/missing/other.dat'=>'bad']));
    check_event(file_get_contents($dir.'/cfg_second.dat')===$before,'Preflight no partial writes');
    reject_event(fn()=>sps_storage_write_batch([$dir.'/cfg_second.dat'=>'bad'],[$dir.'/cfg_second.dat'=>'stale']));
    if (class_exists('DOMDocument')) {
        sps_event_save('second','second',$next,'<p>Edited</p>');
        check_event(file_get_contents($dir.'/content_second.dat')==='<p>Edited</p>','Real HTML change');
        reject_event(fn()=>sps_event_save('second','second',$next,'<script>alert(1)</script>'));
    } else {
        reject_event(fn()=>sps_event_save('second','second',$next,'<p>Edited</p>'));
        check_event(file_get_contents($dir.'/content_second.dat')==='<p>Original</p>','Missing DOM fails closed');
    }
    echo "PASS: $count event history and batch storage checks; DOM=". (class_exists('DOMDocument')?'available':'missing (changed HTML refused)')."\n";
} finally {clean_event($root);}
