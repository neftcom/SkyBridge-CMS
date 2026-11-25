<?php
// Single line-index contract for the eight editorial sections. The caller
// holds the section lock; the original bytes remain available for CAS writes.
function sps_content_index_decode(string $bytes,bool $events=false): array {
    if ($bytes==='') return [];
    $rows=explode("\n",$bytes);
    if (end($rows)==='') array_pop($rows);
    $used=[];
    foreach ($rows as &$row) {
        if (str_ends_with($row,"\r")) $row=substr($row,0,-1);
        $id=$events?$row:explode('^',$row,2)[0];
        if (!System::validPath($id) || isset($used[$id]) || preg_match('/[\x00\r\n]/',$row))
            throw new RuntimeException('Поврежден список материалов.');
        $used[$id]=true;
    }
    unset($row);return $rows;
}
function sps_content_index_read(string $path,bool $events=false): array {
    $bytes=sps_editor_revision_file($path);
    return [$bytes,sps_content_index_decode($bytes,$events)];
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
    if (!System::validPath($id)) throw new RuntimeException('Некорректный ID записи.');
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
    foreach (sps_content_record_files($kind,$id) as $name) $parts[]=sps_editor_revision_file($dir.'/'.$name);
    return sps_editor_revision_hash(...$parts);
}
