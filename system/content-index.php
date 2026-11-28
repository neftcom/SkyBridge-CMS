<?php
require_once __DIR__.'/storage/record-io.php';
// Single line-index contract for the eight editorial sections. The caller
// holds the section lock; the original bytes remain available for CAS writes.
// Also used by public media reads, which deliberately do not bootstrap CMS.
function sps_content_id_valid($id): bool {
    return is_string($id) && preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;
}
function sps_content_index_decode(string $bytes,bool $events=false): array {
    if ($bytes==='') return [];
    $rows=explode("\n",$bytes);
    if (end($rows)==='') array_pop($rows);
    $used=[];
    foreach ($rows as &$row) {
        if (str_ends_with($row,"\r")) $row=substr($row,0,-1);
        $id=$events?$row:explode('^',$row,2)[0];
        if (!sps_content_id_valid($id) || isset($used[$id]) || preg_match('/[\x00\r\n]/',$row))
            throw new RuntimeException('Поврежден список материалов.');
        $used[$id]=true;
    }
    unset($row);return $rows;
}
function sps_content_index_read(string $path,bool $events=false): array {
    $bytes=sps_record_read_bytes($path);
    return [$bytes,sps_content_index_decode($bytes,$events)];
}
// Same validated ordered index for public catalogs, competencies and editors.
function sps_content_index_map(string $path,bool $events=false,bool $optional=false): array {
    $bytes=sps_record_read_bytes($path,$optional);
    if ($bytes===null) return [];
    $map=[];
    foreach (sps_content_index_decode($bytes,$events) as $row)
        $map[$events?$row:explode('^',$row,2)[0]]=$row;
    return $map;
}
function sps_content_index_fields(string $path,bool $events=false,bool $optional=false): array {
    return array_map(static fn(string $row)=>explode('^',$row),sps_content_index_map($path,$events,$optional));
}
function sps_content_index_bytes(array $rows): string {
    foreach ($rows as &$row) {
        if (!is_string($row)) throw new InvalidArgumentException('Некорректная запись.');
        $row=rtrim($row,"\r\n");
        if (preg_match('/[\x00\r\n]/',$row)) throw new InvalidArgumentException('Недопустимый перенос строки.');
    }
    unset($row);
    return $rows?implode("\n",$rows)."\n":'';
}
function sps_content_record_id(string $kind,string $row): string {
    return $kind==='events'?$row:explode('^',$row,2)[0];
}
function sps_content_record_files(string $kind,string $id): array {
    if (!sps_content_id_valid($id)) throw new RuntimeException('Некорректный ID записи.');
    return match($kind) {
        'newstape','scientific','jobs','documents'=>['txt-'.$id.'.dat'],
        'events'=>['cfg_'.$id.'.dat','content_'.$id.'.dat'],
        'experts'=>['cfg-'.$id.'.dat','prev-'.$id.'.dat'],
        'advantages','gratitude'=>[],
        default=>throw new InvalidArgumentException('Неизвестный раздел материалов.')
    };
}
function sps_content_record_revision(string $kind,string $dir,string $row): string {
    $id=sps_content_record_id($kind,$row);$parts=[$kind,$id,$row];
    foreach (sps_content_record_files($kind,$id) as $name) $parts[]=sps_record_read_bytes($dir.'/'.$name);
    return sps_record_revision(...$parts);
}
