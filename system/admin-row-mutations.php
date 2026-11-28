<?php
require_once __DIR__.'/core/module-store.php';
require_once __DIR__.'/editor-revision.php';
require_once __DIR__.'/content-visibility.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/content-trash.php';

// The visible direction is reversed in the four publication lists.
function sps_admin_row_neighbor(string $kind,string $act,int $position): int {
    if (!in_array($act,['up_link','down_link'],true)) throw new InvalidArgumentException('Неизвестное направление.');
    $reverse=in_array($kind,['newstape','scientific','jobs','events'],true);
    return $position+(($act==='up_link')===$reverse?1:-1);
}
function sps_admin_row_revision(string $kind,string $dir,string $act,array $rows,int $position): string {
    if (!isset($rows[$position])) throw new RuntimeException('Материал больше недоступен.');
    $row=$rows[$position];$parts=['sps.row-action.v2',$kind,$act,(string)$position,$row];
    if ($act==='dell' || $act==='visibility') $parts[]=sps_content_record_revision($kind,$dir,$row);
    elseif (in_array($act,['up_link','down_link'],true)) {
        $next=sps_admin_row_neighbor($kind,$act,$position);
        if (!isset($rows[$next])) throw new RuntimeException('Порядок материалов изменился.');
        $parts[]=$rows[$next];
    } else throw new InvalidArgumentException('Неизвестное действие.');
    return sps_editor_revision_hash(...$parts);
}
// Pure planning: a stale token or malformed input cannot write or delete data.
function sps_admin_row_plan(string $kind,string $dir,string $act,array $rows,array $post): array {
    $value=$post['row'] ?? null;
    $position=(is_int($value)||is_string($value))?filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]):false;
    if ($position===false) throw new InvalidArgumentException('Некорректная позиция материала.');
    sps_editor_revision_require(sps_admin_row_revision($kind,$dir,$act,$rows,$position),$post['revision'] ?? null);
    $files=[];
    if ($act==='dell') {
        $files=sps_content_record_files($kind,sps_content_record_id($kind,$rows[$position]));
        unset($rows[$position]);$rows=array_values($rows);
    } elseif ($act==='visibility') {
        $rows[$position]=implode('^',sps_content_row_set_visibility($kind,explode('^',$rows[$position]),$post['content_visibility'] ?? null));
    } else {
        $next=sps_admin_row_neighbor($kind,$act,$position);
        [$rows[$position],$rows[$next]]=[$rows[$next],$rows[$position]];
    }
    return ['rows'=>$rows,'files'=>$files];
}
// Caller holds the existing write lock. Never remove a body until the checked
// index has been installed. The body file names come only from the registry.
function sps_admin_row_apply(string $kind,string $dir,string $act,array $post): void {
    $db=cms_db();
    $apply=static function(PDO $db) use($kind,$dir,$act,$post): void {
        $index=$dir.'/list.dat';[$raw,$rows]=sps_content_index_read($index,$kind==='events');
        $plan=sps_admin_row_plan($kind,$dir,$act,$rows,$post);
        if ($act==='dell') sps_content_trash_capture($kind,$dir,$rows[(int)$post['row']],(int)$post['row']);
        sps_storage_write_batch([$index=>sps_content_index_bytes($plan['rows'])],[$index=>$raw]);
        foreach ($plan['files'] as $name) {
            $file=$dir.'/'.$name;
            if (cms_record_is_file($file)&&!cms_record_unlink($file))
                throw new RuntimeException('Unable to remove material body.');
        }
    };
    if ($db->inTransaction()) $apply($db);else cms_transaction($db,$apply);
}
