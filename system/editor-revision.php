<?php
require_once __DIR__.'/content-index.php';
// A revision covers the complete editable record, not just its article text.
function sps_editor_revision_hash(string ...$parts): string {
    return sps_record_revision(...$parts);
}
function sps_editor_revision_require(string $expected,$provided): void {
    if (!is_string($provided) || !hash_equals($expected,$provided))
        throw new RuntimeException('Материал или его параметры уже изменены. Откройте редактор заново и перенесите свои правки.');
}
function sps_editor_revision_file(string $path): string {
    return sps_record_read_bytes($path);
}
// Call while holding the section read/write lock. List order is not part of a record.
function sps_editor_publication_revision(string $kind,$id): string {
    if (!in_array($kind,['newstape','jobs','scientific','events'],true) || !System::validPath($id))
        throw new RuntimeException('Материал не найден.');
    $dir=sps_data_root().'/modules/'.$kind;
    $rows=sps_content_index_map($dir.'/list.dat',$kind==='events');
    if (isset($rows[$id])) return sps_content_record_revision($kind,$dir,$rows[$id]);
    throw new RuntimeException('Материал удален или его идентификатор изменен.');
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
    $rows=sps_content_index_map($dir.'/list.dat');
    if (isset($rows[$id])) return sps_content_record_revision($module,$dir,$rows[$id]);
    throw new RuntimeException('Карточка удалена или изменена.');
}
function sps_editor_card_revision_input(string $module,$id): string {
    return '<input type="hidden" name="content_revision" value="'.sps_editor_card_revision($module,$id).'">';
}
