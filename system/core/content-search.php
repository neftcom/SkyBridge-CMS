<?php
require_once __DIR__.'/search-text.php';
// Fixed SQL title/id/translation matcher shared by the protected editorial readers.
function cms_content_title_match(PDO $db,string $q): array {
    static $connections=null;
    $connections??=new WeakMap();
    if (!isset($connections[$db])) {
        $db->sqliteCreateFunction('cms_editor_fold','cms_search_title_fold',1);
        $connections[$db]=true;
    }
    $folded=cms_search_title_fold($q);
    return ['(instr(cms_editor_fold(e.title),?)>0 OR instr(e.entry_id,?)>0 OR EXISTS
        (SELECT 1 FROM core_content_translations tr WHERE tr.entry_id=e.entry_id AND instr(cms_editor_fold(tr.title),?)>0))',
        [$folded,$folded,$folded]];
}
