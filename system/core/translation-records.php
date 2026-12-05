<?php
require_once __DIR__.'/document-finalization.php';
require_once __DIR__.'/locale.php';
// Internal persistence only. Owning services authorize the document and
// validate text, field values and aggregate revisions before calling it.
function cms_translation_record_key(string $kind,string $subject,string $locale): array {
    $key=match($kind) {'page'=>'uid','material'=>'entry_id',default=>throw new InvalidArgumentException('Invalid translation kind.')};
    if (!cms_revision_record_identity($key,$subject)) throw new InvalidArgumentException('Invalid translation subject.');
    return [$subject,cms_language($locale)];
}
function cms_translation_record_read(PDO $db,string $kind,string $subject,string $locale): ?array {
    return cms_query($db,'SELECT title,summary,body,revision FROM core_content_translations WHERE subject=? AND locale=?',
        cms_translation_record_key($kind,$subject,$locale))->fetch()?:null;
}
// Material edits use their entry CAS; standalone page translations have their
// own optimistic revision. Both use the same physical header and identity.
function cms_translation_record_write_inside(PDO $db,string $kind,string $subject,string $locale,?array $fields,?int $revision=null): void {
    if (!$db->inTransaction()) throw new LogicException('Translation transaction required.');
    $key=cms_translation_record_key($kind,$subject,$locale);$page=$kind==='page';
    if ($page?($revision===null||$revision<0||$revision===PHP_INT_MAX||($fields===null&&$revision===0)):$revision!==null)
        throw new InvalidArgumentException('Invalid translation revision.');
    $next=$page?$revision+1:1;$eventSubject=null;
    if ($page) {
        // Reserve before reading the parent and retained revision receipts.
        cms_revision_record_reserve_inside($db,'page');
        if (cms_query($db,'SELECT document_subject FROM core_pages WHERE uid=?',[$subject])->fetchColumn()!==$subject)
            throw new DomainException('Use the owning document translations.');
        $eventSubject=cms_history_translation_subject($key[0],$key[1]);
        $previous=cms_history_revision_head($db,'translation',$eventSubject);
        if ($previous===PHP_INT_MAX) throw new DomainException('Translation revision exhausted.');
        if ($revision>0&&$previous>$revision) throw new DomainException('Translation changed.');
        if ($revision===0) $next=$previous+1;
    }
    if ($fields===null) {
        $q=cms_query($db,'DELETE FROM core_content_translations WHERE subject=? AND locale=?'.($page?' AND revision=?':''),
            $page?[...$key,$revision]:$key);
    } else {
        if (count($fields)!==3||array_diff_key($fields,array_fill_keys(['title','summary','body'],true)))
            throw new InvalidArgumentException('Invalid translation fields.');
        foreach($fields as $value) if (!is_string($value)||!preg_match('//u',$value)||str_contains($value,"\0")) throw new InvalidArgumentException('Invalid translation text.');
        $values=[$fields['title'],$fields['summary'],$fields['body']];
        if ($page&&$revision>0) $q=cms_query($db,'UPDATE core_content_translations SET title=?,summary=?,body=?,revision=revision+1 WHERE subject=? AND locale=? AND revision=?',
            [...$values,...$key,$revision]);
        else $q=cms_query($db,'INSERT INTO core_content_translations(subject,locale,title,summary,body,revision) VALUES(?,?,?,?,?,?)'.
            ($page?' ON CONFLICT(subject,locale) DO NOTHING':' ON CONFLICT(subject,locale) DO UPDATE SET title=excluded.title,summary=excluded.summary,body=excluded.body'),
            [...$key,...$values,$next]);
    }
    if ($page) {
        if ($q->rowCount()!==1) throw new DomainException('Translation changed.');
        cms_document_translation_finalize_inside($db,$key[0],$key[1],$next,$fields);
    }
}

// Restore as a new revision. Both the live CAS and the history head must
// match what the owner saw, including an absent/deleted translation.
function cms_translation_record_restore_inside(PDO $db,string $uid,string $locale,int $version,int $live,int $head): void {
    if (!$db->inTransaction()) throw new LogicException('Translation transaction required.');
    $key=cms_translation_record_key('page',$uid,$locale);
    cms_revision_record_reserve_inside($db,'page');
    $subject=cms_history_translation_subject(...$key);
    if (cms_history_revision_head($db,'translation',$subject)!==$head||
        (int)(cms_translation_record_read($db,'page',$uid,$locale)['revision']??0)!==$live)
        throw new DomainException('Translation history changed.');
    $raw=cms_history_read_raw($db,'translation',$subject,$version);
    if ($raw===null) throw new DomainException('Translation version unavailable.');
    $fields=cms_history_decode('translation',$subject,$version,$raw)['fields'];
    if ($fields===null) throw new DomainException('Choose a retained translation, not a deletion marker.');
    // Revalidate the editor contract before restoring historical text.
    require_once __DIR__.'/plain-text.php';
    $fields=['title'=>cms_plain_text($fields['title'],4096),'summary'=>cms_plain_text($fields['summary'],8192,true),
        'body'=>cms_plain_text($fields['body'],2000000,true)];
    cms_translation_record_write_inside($db,'page',$uid,$locale,$fields,$live);
}
