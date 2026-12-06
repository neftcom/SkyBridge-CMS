<?php
require_once __DIR__.'/drafts.php';
require_once dirname(__DIR__,2).'/system/core/content-import.php';

// The owner chooses a structure and maps metadata to its own fields.
function sps_digest_transfer_values(array $item,$mapping): array {
    if (!is_string($mapping)||!preg_match('//u',$mapping)) throw new InvalidArgumentException('Invalid field mapping.');
    $available=['source_url'=>sps_digest_url($item['url']??''),'source_title'=>$item['title']??'',
        'source_date'=>$item['date']??'','event_date'=>$item['event_date']??'','event_status'=>$item['event_status']??'',
        'source_name'=>$item['source']??'','source_kind'=>$item['kind']??''];
    $values=[];
    foreach(preg_split('/\R/u',trim($mapping)) as $line) {
        if ($line==='') continue;
        if (!preg_match('/^([a-z][a-z0-9_-]{0,62})\s*=\s*([a-z_]+)$/D',trim($line),$m)||
            !array_key_exists($m[2],$available)||isset($values[$m[1]])) throw new InvalidArgumentException('Invalid or repeated field mapping.');
        $values[$m[1]]=$available[$m[2]];
    }
    return $values;
}
function sps_digest_transfer_to_core($id,$revision,$typeKey,$typeRevision,string $mode='ai',$confirmed=false,$mapping='',$sets=[],$sourceLocale=null): array {
    $id=cms_content_import_hash($id);$revision=cms_content_import_hash($revision);
    $key=cms_content_key($typeKey);$schema=cms_content_revision($typeRevision,1);
    if (!in_array($mode,['ai','source'],true)||($mode==='source'&&$confirmed!==true)) throw new InvalidArgumentException('Confirm the right to import source metadata.');
    if (!is_array($sets)||!array_is_list($sets)) throw new InvalidArgumentException('Invalid grouping.');
    $db=cms_db();
    return cms_transaction($db,static function(PDO $db) use($id,$revision,$key,$schema,$mode,$mapping,$sets,$sourceLocale): array {
        // Source validation and canonical import share a writer snapshot.
        cms_store_reserve_inside($db);
        $existing=cms_content_import_lookup($db,'news-digest',$id);
        if ($existing) {
            if ($existing['entry_id']===null) throw new DomainException('Черновик удален; квитанция импорта сохранена.');
            if ($existing['type_key']!==$key) throw new DomainException('Материал уже импортирован в другую структуру.');
            return ['entry_id'=>$existing['entry_id'],'type_key'=>$key,'created'=>false,'source_changed'=>!hash_equals($existing['evidence_sha256'],$revision)];
        }
        $snapshot=sps_digest_candidate_snapshot($db,$id);$state=$snapshot['state'];
        $item=$state['items'][$id]??null;
        if (!$item||isset($snapshot['context']['blocked'][$id])||
            !hash_equals(sps_digest_candidate_revision($item,$mode),$revision))
            throw new DomainException('Источник или черновик изменился. Обновите редакционную очередь.');
        if ($mode==='ai') {
            $item=sps_digest_ready_candidate($id,$state,$snapshot['context']);$draft=$item['draft'];
            $locale=cms_language_settings()['digest'];
        } else {
            if (!sps_digest_source_ready($item,$state)) throw new DomainException('Источник недоступен для переноса.');
            $text=$item['source_text']??'';
            if ($text==='') $text=$item['excerpt']??'';
            $draft=['title'=>$item['title'],'summary'=>$item['excerpt']??'','paragraphs'=>preg_split('/\R+/u',$text)];
            $locale=cms_language($sourceLocale);
        }
        return cms_content_import_draft($db,'news-digest',$id,$revision,[
            'type_key'=>$key,'type_revision'=>$schema,'title'=>$draft['title'],'summary'=>$draft['summary'],
            'paragraphs'=>$draft['paragraphs'],'locale'=>$locale,'source_url'=>sps_digest_url($item['url']??''),
            'values'=>sps_digest_transfer_values($item,$mapping),'sets'=>$sets,
            'aliases'=>array_map('cms_content_import_alias_hash',sps_digest_strong_keys($item))
        ],cms_owner_id($db));
    });
}
