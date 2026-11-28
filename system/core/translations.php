<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/locale.php';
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
    $row=cms_query(cms_db(),'SELECT title,description,body,revision FROM core_page_translations WHERE page_uid=? AND locale=?',[$uid,cms_language($locale)])->fetch();
    return $row?:null;
}
function cms_plain_text($value,int $maxBytes,bool $allowEmpty=false): string {
    if (!is_string($value) || strlen($value)>$maxBytes || !preg_match('//u',$value) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))
        throw new InvalidArgumentException('Invalid text.');
    $value=trim($value);
    if (!$allowEmpty && $value==='') throw new InvalidArgumentException('Text is required.');
    return $value;
}
function cms_translation_save(string $uid,string $locale,$title,$description,$body,int $revision): void {
    if (cms_page_by_uid($uid)===null) throw new InvalidArgumentException('Page not found.');
    $args=[cms_plain_text($title,4096),cms_plain_text($description,8192,true),cms_plain_text($body,2000000,true)];
    $locale=cms_language($locale);$db=cms_db();
    if ($revision===0) cms_query($db,'INSERT INTO core_page_translations(title,description,body,page_uid,locale) VALUES(?,?,?,?,?)',[...$args,$uid,$locale]);
    else if (cms_query($db,'UPDATE core_page_translations SET title=?,description=?,body=?,revision=revision+1 WHERE page_uid=? AND locale=? AND revision=?',[...$args,$uid,$locale,$revision])->rowCount()!==1)
        throw new DomainException('Translation changed.');
}
function cms_translation_delete(string $uid,string $locale,int $revision): void {
    if (cms_query(cms_db(),'DELETE FROM core_page_translations WHERE page_uid=? AND locale=? AND revision=?',[$uid,cms_language($locale),$revision])->rowCount()!==1)
        throw new DomainException('Translation changed.');
}
