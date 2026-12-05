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
    $write=static function(PDO $db) use($uid,$locale,$fields,$revision): void {
        if (cms_query($db,'SELECT 1 FROM core_pages WHERE uid=?',[$uid])->fetchColumn()===false) throw new InvalidArgumentException('Page not found.');
        if (cms_query($db,'SELECT 1 FROM core_content_pages WHERE page_uid=?',[$uid])->fetchColumn()!==false) throw new DomainException('Use content translations.');
        cms_translation_record_write_inside($db,'page',$uid,$locale,$fields,$revision);
    };
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
function cms_translation_delete(string $uid,string $locale,int $revision): void {
    $db=cms_db();$write=static fn(PDO $db)=>cms_translation_record_write_inside($db,'page',$uid,$locale,null,$revision);
    if ($db->inTransaction()) $write($db);else cms_transaction($db,$write);
}
