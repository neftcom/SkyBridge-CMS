<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/plain-text.php';
require_once __DIR__.'/locale.php';
require_once __DIR__.'/translation-records.php';
require_once dirname(__DIR__).'/page-routes.php';
function cms_page_by_uid(string $uid,bool $published=false): ?string {
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid)) return null;
    $db=cms_page_db();
    if (!$db) {
        $p=cms_page_seed();return $p['uid']===$uid?$p['slug']:null;
    }
    $sql='SELECT slug FROM core_pages WHERE uid=?'.($published?' AND access=1 AND published=1':'');
    $slug=cms_query($db,$sql,[$uid])->fetchColumn();
    return $slug!==false?$slug:null;
}
function cms_translation(string $uid,string $locale): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/D',$uid) || !cms_db_exists()) return null;
    $row=cms_translation_record_read(cms_db(),'page',$uid,$locale);
    return $row===null?null:['title'=>$row['title'],'description'=>$row['summary'],'body'=>$row['body'],'revision'=>$row['revision']];
}
function cms_translation_save(string $uid,string $locale,$title,$description,$body,int $revision): void {
    cms_translation_record_key('page',$uid,$locale);
    $fields=['title'=>cms_plain_text($title,4096),'summary'=>cms_plain_text($description,8192,true),'body'=>cms_plain_text($body,2000000,true)];
    $db=cms_db();
    $write=static fn(PDO $db)=>cms_translation_record_write_inside($db,'page',$uid,$locale,$fields,$revision);
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
function cms_translation_delete(string $uid,string $locale,int $revision): void {
    $db=cms_db();$write=static fn(PDO $db)=>cms_translation_record_write_inside($db,'page',$uid,$locale,null,$revision);
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}

// Administration only; the controller already authenticates the owner.
function cms_translation_history(string $uid,string $locale): array {
    $db=cms_db();
    $read=static function(PDO $db) use($uid,$locale): array {
        if (cms_query($db,'SELECT document_subject FROM core_pages WHERE uid=?',[$uid])->fetchColumn()!==$uid) return [];
        return cms_history_list($db,'translation',cms_history_translation_subject($uid,$locale));
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_translation_restore(string $uid,string $locale,int $version,int $live,int $head): void {
    $db=cms_db();
    cms_transaction($db,static fn(PDO $db)=>cms_translation_record_restore_inside($db,$uid,$locale,$version,$live,$head));
}
