<?php
require_once __DIR__.'/editor-revision.php';
require_once __DIR__.'/storage/paths.php';
require_once __DIR__.'/storage-atomic.php';
function sps_content_trash_root(string $dir): string {
    $root=$dir.'/trash';
    if (!is_dir($root) && !mkdir($root,0700) && !is_dir($root)) throw new RuntimeException('Корзина недоступна.');
    if (is_link($root)||realpath($root)!==$root) throw new RuntimeException('Недопустимый каталог корзины.');
    return $root;
}
// Snapshot before index removal. Plain JSON retains media references for inventory;
// base64 preserves exact bytes even for legacy non-UTF8 bodies.
function sps_content_trash_capture(string $kind,string $dir,string $row,int $position): string {
    $id=sps_content_record_id($kind,$row);$files=[];$references=$row;
    foreach(sps_content_record_files($kind,$id) as $name) {
        $raw=sps_editor_revision_file($dir.'/'.$name);
        $files[$name]=['bytes'=>base64_encode($raw),'sha256'=>hash('sha256',$raw)];
        $references.="\n".$raw;
    }
    if (!preg_match('//u',$row)) throw new RuntimeException('Некорректная кодировка индекса.');
    $token=bin2hex(random_bytes(16));$path=sps_content_trash_root($dir).'/'.$token.'.json';
    $record=['schema'=>'sps.content-trash','version'=>1,'kind'=>$kind,'id'=>$id,'row'=>$row,'position'=>$position,'removed'=>time(),'files'=>$files,'references'=>$references];
    sps_storage_atomic($path,json_encode($record,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
    return $token;
}
function sps_content_trash_read(string $kind,string $dir,string $token): array {
    if (!preg_match('/^[a-f0-9]{32}$/D',$token)) throw new InvalidArgumentException('Некорректная запись корзины.');
    $path=sps_content_trash_root($dir).'/'.$token.'.json';
    $raw=sps_editor_revision_file($path);$r=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    if (($r['schema']??null)!=='sps.content-trash'||($r['version']??null)!==1||($r['kind']??null)!==$kind
        ||!is_string($r['row']??null)||!is_string($r['id']??null)||!is_int($r['position']??null)||$r['position']<0
        ||!is_int($r['removed']??null)||!is_array($r['files']??null)) throw new RuntimeException('Повреждена запись корзины.');
    $rows=sps_content_index_decode($r['row']."\n",$kind==='events');
    if(count($rows)!==1||$rows[0]!==$r['row']||sps_content_record_id($kind,$r['row'])!==$r['id']) throw new RuntimeException('Поврежден адрес материала.');
    $names=sps_content_record_files($kind,$r['id']);
    if(array_keys($r['files'])!==$names) throw new RuntimeException('Поврежден состав записи.');
    foreach($r['files'] as $name=>$item) {
        $bytes=is_string($item['bytes']??null)?base64_decode($item['bytes'],true):false;
        if($bytes===false||!is_string($item['sha256']??null)||!hash_equals($item['sha256'],hash('sha256',$bytes))) throw new RuntimeException('Поврежден файл корзины.');
        $r['files'][$name]=$bytes;
    }
    return $r+['token'=>$token,'revision'=>hash('sha256',$raw),'path'=>$path];
}
// Caller holds section write lock and global content-backup gate.
function sps_content_trash_restore(string $kind,string $dir,string $token,$revision): string {
    $r=sps_content_trash_read($kind,$dir,$token);sps_editor_revision_require($r['revision'],$revision);
    $index=$dir.'/list.dat';[$raw,$rows]=sps_content_index_read($index,$kind==='events');
    foreach($rows as $row) if(sps_content_record_id($kind,$row)===$r['id']) throw new RuntimeException('Адрес уже занят.');
    $files=[];$expected=[];
    foreach($r['files'] as $name=>$bytes) {
        $path=$dir.'/'.$name;
        if(is_link($path)||file_exists($path)) throw new RuntimeException('Исходный файл уже существует.');
        $files[$path]=$bytes;$expected[$path]=null;
    }
    array_splice($rows,min($r['position'],count($rows)),0,[$r['row']]);
    $files[$index]=sps_content_index_bytes($rows);$expected[$index]=$raw;
    sps_storage_write_batch($files,$expected);
    if(!@unlink($r['path'])) error_log('SPS: restored record; trash entry requires cleanup');
    return $r['id'];
}
