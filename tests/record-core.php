<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/system/storage/paths.php';
require_once dirname(__DIR__).'/system/storage-atomic.php';
require_once dirname(__DIR__).'/system/content-index.php';
require_once dirname(__DIR__).'/system/editor-revision.php';
require_once dirname(__DIR__).'/system/competencies.php';
require_once dirname(__DIR__).'/system/core/site-editor/article.php';
$n=0;
function core_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function core_reject(callable $fn): void {try {$fn();} catch (RuntimeException|JsonException $e) {core_check(true,'Rejected invalid record');return;}throw new LogicException('Accepted invalid record');}
$root=sys_get_temp_dir().'/sps-record-core-'.bin2hex(random_bytes(10));
mkdir($root,0700);mkdir($root.'/data');mkdir($root.'/data/modules');mkdir($root.'/data/modules/advantages');
$path=$root.'/data/modules/advantages/list.dat';
try {
    core_check(sps_record_read_bytes($path,true)===null,'Absent optional');
    core_reject(fn()=>sps_record_read_bytes($path));
    core_check(sps_content_index_fields($path,false,true)===[],'Absent catalog');
    file_put_contents($path,'');
    core_check(sps_record_read_bytes($path)==='' && sps_content_index_fields($path)===[],'Empty existing catalog');
    $bytes="100^Первый^icon^\r\nsecond^Second^icon^hidden^\n";
    file_put_contents($path,$bytes);
    core_check(sps_content_index_read($path)[0]===$bytes,'Original revision bytes');
    $map=sps_content_index_map($path);
    core_check(array_keys($map)===[100,'second'],'Stable ordering and keys');
    $fields=sps_content_index_fields($path);
    core_check($fields[100]===['100','Первый','icon',''],'Record fields unchanged');
    core_check(sps_competence_catalog($root)===$fields,'Competency and common catalog agree');
    core_check(sps_record_revision('ab','c')!==sps_record_revision('a','bc'),'Framed hash');
    core_check(sps_editor_revision_hash($bytes,'abc')===sps_record_revision($bytes,'abc'),'Revision compatibility');
    core_check(sps_editor_revision_file($path)===$bytes,'Read compatibility');
    sps_storage_write_batch([$path=>"third^New^\n"],[$path=>$bytes]);
    core_check(sps_content_index_map($path)===['third'=>'third^New^'],'CAS write');
    core_reject(fn()=>sps_storage_write_batch([$path=>'overwritten'],[$path=>$bytes]));
    core_check(sps_record_read_bytes($path)==="third^New^\n",'CAS failed without modification');
    foreach (["a^x\na^y\n","../x^bad\n","a^x\n\nb^y\n","a^x\0\n"] as $bad) {
        file_put_contents($path,$bad);
        core_reject(fn()=>sps_content_index_fields($path));
        core_reject(fn()=>sps_competence_catalog($root));
    }
    file_put_contents($path,"event-1\r\nevent-2\n");
    core_check(sps_content_index_fields($path,true)===['event-1'=>['event-1'],'event-2'=>['event-2']],'Event format');
    file_put_contents($path,'{"hello":"world"}');
    core_check(sps_storage_json_read($path)===['hello'=>'world'],'JSON reader');
    core_check(sps_storage_json_read($path.'.missing',['x'=>1])===['x'=>1],'JSON default');
    file_put_contents($path,'<p>Original HTML</p>');
    core_check(sps_article_read($path)['source_html']==='<p>Original HTML</p>','Article reader');
    unlink($path);mkdir($path);
    core_reject(fn()=>sps_record_read_bytes($path,true));core_reject(fn()=>sps_storage_json_read($path));
    rmdir($path);symlink($root.'/missing',$path);
    core_reject(fn()=>sps_record_read_bytes($path,true));core_reject(fn()=>sps_content_index_fields($path,false,true));
    echo "PASS: $n record-core checks\n";
} finally {
    if (is_link($path)||is_file($path)) unlink($path);
    elseif (is_dir($path)) rmdir($path);
    rmdir(dirname($path));rmdir($root.'/data/modules');rmdir($root.'/data');rmdir($root);
}
