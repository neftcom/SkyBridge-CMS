<?php
require_once __DIR__.'/storage/record-io.php';
require_once __DIR__.'/core/history-store.php';
// A revision covers the complete editable record, not just its article text.
function sps_editor_revision_hash(string ...$parts): string {
    return sps_record_revision(...$parts);
}
function sps_editor_revision_require(string $expected,$provided): void {
    if (!cms_history_token_matches($expected,$provided))
        throw new RuntimeException('Материал или его параметры уже изменены. Откройте редактор заново и перенесите свои правки.');
}
function sps_editor_revision_file(string $path): string {
    return sps_record_read_bytes($path);
}
