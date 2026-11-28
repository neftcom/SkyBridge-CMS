<?php
require_once __DIR__.'/drafts.php';
require_once dirname(__DIR__,2).'/system/core/content-import.php';

// The editor, not AI, chooses the target definition. Source content is a
// snapshot; successful transfer is not a publication receipt or channel send.
function sps_digest_transfer_to_core($id,$revision,$typeKey,$typeRevision): array {
    $id=cms_content_import_hash($id);$revision=cms_content_import_hash($revision);
    $key=cms_content_key($typeKey);$schema=cms_content_revision($typeRevision,1);
    $lock=sps_storage_lock(sps_digest_prepare().'/write.lock',true);
    try {
        $db=cms_db();
        $existing=cms_content_import_lookup($db,'news-digest',$id);
        if ($existing) {
            if ($existing['entry_id']===null) throw new DomainException('Черновик удален; квитанция импорта сохранена.');
            if ($existing['type_key']!==$key) throw new DomainException('Материал уже импортирован в другую структуру.');
            return ['entry_id'=>$existing['entry_id'],'type_key'=>$key,'created'=>false,
                'source_changed'=>!hash_equals($existing['evidence_sha256'],$revision)];
        }
        $item=sps_digest_ready_candidate($id);
        if (($item['kind']??'')==='event'||!hash_equals(sps_digest_candidate_revision($item),$revision))
            throw new DomainException('Источник или черновик изменился. Обновите редакционную очередь.');
        $draft=$item['draft'];
        $url=$item['url']??'';
        // Text-only/manual identities are not fabricated as external URLs.
        if (!is_string($url)||!preg_match('~^https?://~i',$url)) $url='';
        return cms_content_import_draft($db,'news-digest',$id,$revision,[
            'type_key'=>$key,'type_revision'=>$schema,'title'=>$draft['title'],'summary'=>$draft['summary'],
            'paragraphs'=>$draft['paragraphs'],'locale'=>cms_language_settings()['digest'],'source_url'=>$url
        ],cms_owner_id($db));
    } finally {fclose($lock);}
}
