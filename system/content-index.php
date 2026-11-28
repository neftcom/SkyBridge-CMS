<?php
require_once __DIR__.'/storage/record-io.php';
// Delimited record index contract for independently deployed records providers. The caller
// holds the section lock; the original bytes remain available for CAS writes.
// Also used by public media reads, which deliberately do not bootstrap CMS.
function sps_content_id_valid($id): bool {
    return is_string($id) && preg_match('/^[a-zA-Z0-9]+(?:[._-][a-zA-Z0-9]+)*$/D',$id)===1;
}
function sps_content_index_decode(string $bytes): array {
    if ($bytes==='') return [];
    $rows=explode("\n",$bytes);
    if (end($rows)==='') array_pop($rows);
    $used=[];
    foreach ($rows as &$row) {
        if (str_ends_with($row,"\r")) $row=substr($row,0,-1);
        $id=explode('^',$row,2)[0];
        if (!sps_content_id_valid($id) || isset($used[$id]) || preg_match('/[\x00\r\n]/',$row))
            throw new RuntimeException('Поврежден список материалов.');
        $used[$id]=true;
    }
    unset($row);return $rows;
}
function sps_content_index_read(string $path): array {
    $bytes=sps_record_read_bytes($path);
    return [$bytes,sps_content_index_decode($bytes)];
}
// Same validated ordered index for public catalogs, competencies and editors.
function sps_content_index_map(string $path,bool $optional=false): array {
    $bytes=sps_record_read_bytes($path,$optional);
    if ($bytes===null) return [];
    $map=[];
    foreach (sps_content_index_decode($bytes) as $row)
        $map[explode('^',$row,2)[0]]=$row;
    return $map;
}
function sps_content_index_fields(string $path,bool $optional=false): array {
    return array_map(static fn(string $row)=>explode('^',$row),sps_content_index_map($path,$optional));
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
