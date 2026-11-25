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

// Complete revisions for catalog cards; visibility is part of their index row.
// Used under the same lock as the publication edit forms.
function sps_editor_card_revision(string $module,$id): string {
    if (!in_array($module,['advantages','documents','gratitude','experts'],true) || !System::validPath($id))
        throw new RuntimeException('Карточка не найдена.');
    $dir=sps_data_root().'/modules/'.$module;
    $matches=[];
    foreach (explode("\n",sps_editor_revision_file($dir.'/list.dat')) as $line) {
        $line=rtrim($line,"\r");
        if (explode('^',$line,2)[0]===$id) $matches[]=$line;
    }
    if (count($matches)!==1) throw new RuntimeException('Карточка удалена или изменена.');
    $parts=[$module,$id,$matches[0]];
    if ($module==='documents') $parts[]=sps_editor_revision_file($dir.'/txt-'.$id.'.dat');
    if ($module==='experts') {
        $parts[]=sps_editor_revision_file($dir.'/cfg-'.$id.'.dat');
        $parts[]=sps_editor_revision_file($dir.'/prev-'.$id.'.dat');
    }
    return sps_editor_revision_hash(...$parts);
}
function sps_editor_card_revision_input(string $module,$id): string {
    return '<input type="hidden" name="content_revision" value="'.sps_editor_card_revision($module,$id).'">';
}
