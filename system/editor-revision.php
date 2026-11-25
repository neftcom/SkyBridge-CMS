<?php
// A revision covers the complete editable record, not just its article text.
function sps_editor_revision_hash(string ...$parts): string {
    $hash=hash_init('sha256');
    foreach ($parts as $part) {
        hash_update($hash,strlen($part).':');
        hash_update($hash,$part);
    }
    return hash_final($hash);
}
function sps_editor_revision_require(string $expected,$provided): void {
    if (!is_string($provided) || !hash_equals($expected,$provided))
        throw new RuntimeException('Материал или его параметры уже изменены. Откройте редактор заново и перенесите свои правки.');
}
function sps_editor_revision_file(string $path): string {
    if (is_link($path) || !is_file($path) || ($bytes=file_get_contents($path))===false)
        throw new RuntimeException('Материал больше недоступен.');
    return $bytes;
}
// Call while holding the section read/write lock. List order is not part of a record.
function sps_editor_publication_revision(string $kind,$id): string {
    if (!in_array($kind,['newstape','jobs','scientific','events'],true) || !System::validPath($id))
        throw new RuntimeException('Материал не найден.');
    $dir=sps_data_root().'/modules/'.$kind;
    $rows=explode("\n",sps_editor_revision_file($dir.'/list.dat'));
    $matches=[];
    foreach ($rows as $line) {
        $line=rtrim($line,"\r");
        if (($kind==='events'?$line:explode('^',$line,2)[0])===$id) $matches[]=$line;
    }
    if (count($matches)!==1) throw new RuntimeException('Материал удален или его идентификатор изменен.');
    if ($kind==='events') return sps_editor_revision_hash($kind,$id,$matches[0],
        sps_editor_revision_file($dir.'/cfg_'.$id.'.dat'),sps_editor_revision_file($dir.'/content_'.$id.'.dat'));
    return sps_editor_revision_hash($kind,$id,$matches[0],sps_editor_revision_file($dir.'/txt-'.$id.'.dat'));
}
function sps_editor_publication_revision_input(string $kind,$id): string {
    return '<input type="hidden" name="publication_revision" value="'.sps_editor_publication_revision($kind,$id).'">';
}
