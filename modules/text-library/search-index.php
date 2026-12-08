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
// Rebuild and verification share exactly the canonical projection and pinned
// source lookup. The resulting postings are derived data, not access grants.
function mod_text_library__index_scope(PDO $db,int $edition,int $revision): array {
    mod_text_library__transaction($db);
    $e=mod_text_library__row($db,'edition',$edition);
    if(!$e||$e['state']!=='published'||(int)$e['revision']!==$revision) throw new DomainException('Published edition changed.');
    $w=mod_text_library__row($db,'work',(int)$e['work_id']);
    if(!$w) throw new DomainException('Work unavailable.');
    return [$e,$w,mod_text_library__source($db,$w['entry_id'],(int)$w['entry_revision'])];
}
function mod_text_library__index_sections(PDO $db,array $scope): iterable {
    [$e,$w,$workSource]=$scope;$mark=cms_search_index_revision();
    $rows=cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id=? ORDER BY id',[(int)$e['id']]);
    try {
        foreach(mod_text_library__batches($rows) as $batch) {
            $entries=cms_content_entries_many($db,array_values(array_filter(array_column($batch,'entry_id'),'is_string')));
            foreach($batch as $s) {
                $source=$entries[$s['entry_id']??'']??null;
                if($s['entry_revision']===null||($source!==null&&(int)$source['revision']!==(int)$s['entry_revision'])) $source=null;
                yield (int)$s['id']=>[$mark,...cms_search_index_grams(mod_text_library__index_text($s,$w,$e,$source,$workSource))];
            }
        }
    } finally {$rows->closeCursor();}
}
function mod_text_library__index_edition(PDO $db,int $edition,int $revision): void {
    $scope=mod_text_library__index_scope($db,$edition,$revision);
    mod_text_library__index_clear($db,$edition);
    foreach(mod_text_library__index_sections($db,$scope) as $id=>$grams) {
        foreach(array_chunk($grams,300) as $chunk) {
            $args=[];foreach($chunk as $gram) array_push($args,$gram,$id);
            cms_query($db,'INSERT INTO mod_text_library__search_postings(gram,section_id) VALUES '.implode(',',array_fill(0,count($chunk),'(?,?)')),$args);
        }
    }
    cms_query($db,'INSERT INTO mod_text_library__search_ready(edition_id) VALUES(?)',[$edition]);
}
function mod_text_library__index_work(PDO $db,int $work): void {
    $editions=cms_query($db,"SELECT id,revision FROM mod_text_library__editions WHERE work_id=? AND state='published'",[$work])->fetchAll();
    foreach($editions as $e) mod_text_library__index_edition($db,(int)$e['id'],(int)$e['revision']);
}
// The same readiness predicate is used by search and post-repair checks.
function mod_text_library__index_stale_sql(): string {
    return '(ready.edition_id IS NULL OR EXISTS (SELECT 1 FROM mod_text_library__sections sec
        WHERE sec.edition_id=e.id AND NOT EXISTS (SELECT 1 FROM mod_text_library__search_postings post
            WHERE post.gram=? AND post.section_id=sec.id)))';
}
function mod_text_library__index_verify_edition(PDO $db,int $edition,int $revision): void {
    mod_text_library__transaction($db);
    $sql="SELECT 1 FROM mod_text_library__editions e LEFT JOIN mod_text_library__search_ready ready ON ready.edition_id=e.id
        WHERE e.id=? AND e.revision=? AND e.state='published' AND NOT ".mod_text_library__index_stale_sql();
    if(cms_query($db,$sql,[$edition,$revision,cms_search_index_revision()])->fetchColumn()===false)
        throw new DomainException('Library projection repair did not verify.');
    // Read every posting of each section through the section index. A
    // version marker alone cannot establish completeness or detect extras.
    foreach(mod_text_library__index_sections($db,mod_text_library__index_scope($db,$edition,$revision)) as $id=>$grams) {
        $expected=array_fill_keys($grams,true);
        $rows=cms_query($db,'SELECT gram FROM mod_text_library__search_postings WHERE section_id=?',[$id]);
        try {
            foreach($rows as $row) {
                $gram=$row['gram'];
                if(!isset($expected[$gram])) throw new DomainException('Unexpected library search posting.');
                unset($expected[$gram]);
            }
        } finally {$rows->closeCursor();}
        if($expected) throw new DomainException('Missing library search posting.');
    }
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
    $mark=cms_search_index_revision();
    $stale=mod_text_library__index_stale_sql();
    if(cms_query($db,'SELECT 1'.$from.' LEFT JOIN mod_text_library__search_ready ready ON ready.edition_id=e.id WHERE '.$where.' AND '.$stale.' LIMIT 1',[...$args,$mark])->fetchColumn()!==false)
        throw new RuntimeException('Library search index requires owner rebuild.');
    $grams=cms_search_index_query_grams($terms);
    if(!$grams) return;
    $in=implode(',',array_fill(0,count($grams),'?'));
    $sql='SELECT s.*,e.work_id FROM (SELECT section_id FROM mod_text_library__search_postings WHERE gram IN ('.$in.') GROUP BY section_id HAVING count(*)=?) candidate
        JOIN mod_text_library__sections s ON s.id=candidate.section_id JOIN mod_text_library__editions e ON e.id=s.edition_id
        JOIN mod_text_library__works w ON w.id=e.work_id'.$grant.' WHERE '.$where.' ORDER BY e.work_id,e.id,s.id';
    yield from cms_query($db,$sql,[...$grams,count($grams),...$args]);
}
