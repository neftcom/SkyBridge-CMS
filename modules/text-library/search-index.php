<?php
require_once dirname(__DIR__,2).'/system/core/search-text.php';
// Library-owned bibliographic projection using common core text normalization.
// The index is not a document store or authorization decision.
function mod_text_library__index_text(array $s,array $w,array $e,?array $source,?array $workSource): string {
    return implode("\n",[$s['label'],$s['reference'],$source===null?'':cms_html_plain_text($source['body']),
        $workSource['title']??'',$w['author'],$w['identifiers'],$w['collection'],$w['kind'],
        $e['title'],$e['language'],$e['kind'],$e['contributor'],$e['bibliography'],$e['date_note']]);
}
function mod_text_library__index_clear(PDO $db,int $edition): void {
    mod_text_library__transaction($db);
    cms_query($db,'DELETE FROM mod_text_library__search_postings WHERE section_id IN (SELECT id FROM mod_text_library__sections WHERE edition_id=?)',[$edition]);
    cms_query($db,'DELETE FROM mod_text_library__search_ready WHERE edition_id=?',[$edition]);
}
function mod_text_library__index_edition(PDO $db,int $edition,int $revision): void {
    mod_text_library__transaction($db);
    $e=mod_text_library__row($db,'edition',$edition);
    if(!$e||$e['state']!=='published'||(int)$e['revision']!==$revision) throw new DomainException('Published edition changed.');
    $w=mod_text_library__row($db,'work',(int)$e['work_id']);
    if(!$w) throw new DomainException('Work unavailable.');
    $workSource=mod_text_library__source($db,$w['entry_id'],(int)$w['entry_revision']);
    mod_text_library__index_clear($db,$edition);
    foreach(cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id=? ORDER BY id',[$edition]) as $s) {
        $source=mod_text_library__source($db,$s['entry_id'],$s['entry_revision']===null?null:(int)$s['entry_revision']);
        $text=mod_text_library__index_text($s,$w,$e,$source,$workSource);
        foreach(array_chunk(cms_search_index_grams($text),300) as $chunk) {
            $args=[];foreach($chunk as $gram) array_push($args,$gram,(int)$s['id']);
            cms_query($db,'INSERT INTO mod_text_library__search_postings(gram,section_id) VALUES '.implode(',',array_fill(0,count($chunk),'(?,?)')),$args);
        }
    }
    cms_query($db,'INSERT INTO mod_text_library__search_ready(edition_id) VALUES(?)',[$edition]);
}
function mod_text_library__index_work(PDO $db,int $work): void {
    $editions=cms_query($db,"SELECT id,revision FROM mod_text_library__editions WHERE work_id=? AND state='published'",[$work])->fetchAll();
    foreach($editions as $e) mod_text_library__index_edition($db,(int)$e['id'],(int)$e['revision']);
}
// Require a completed rebuild instead of silently returning incomplete
// results after schema maintenance. Only the authenticated owner rebuilds.
function mod_text_library__index_candidates(PDO $db,string $collection,int $work,int $edition,array $terms,bool $licensed=false): iterable {
    $where="e.state='published'";$args=[];
    if($collection!=='') {$where.=' AND w.collection=?';$args[]=$collection;}
    if($work) {$where.=' AND e.work_id=?';$args[]=$work;}
    if($edition) {$where.=' AND e.id=?';$args[]=$edition;}
    $from=' FROM mod_text_library__editions e JOIN mod_text_library__works w ON w.id=e.work_id';
    $grant=$licensed?' JOIN mod_text_library__ai_grants g ON g.edition_id=e.id AND g.edition_revision=e.revision':'';
    $from.=$grant;
    // No count or result is exposed before the readiness and live ACL checks.
    if(cms_query($db,'SELECT 1'.$from.' LEFT JOIN mod_text_library__search_ready ready ON ready.edition_id=e.id WHERE '.$where.' AND ready.edition_id IS NULL LIMIT 1',$args)->fetchColumn()!==false)
        throw new RuntimeException('Library search index requires owner rebuild.');
    $grams=cms_search_index_query_grams($terms);
    if(!$grams) return;
    $in=implode(',',array_fill(0,count($grams),'?'));
    $sql='SELECT s.*,e.work_id FROM (SELECT section_id FROM mod_text_library__search_postings WHERE gram IN ('.$in.') GROUP BY section_id HAVING count(*)=?) candidate
        JOIN mod_text_library__sections s ON s.id=candidate.section_id JOIN mod_text_library__editions e ON e.id=s.edition_id
        JOIN mod_text_library__works w ON w.id=e.work_id'.$grant.' WHERE '.$where.' ORDER BY e.work_id,e.id,s.id';
    yield from cms_query($db,$sql,[...$grams,count($grams),...$args]);
}
