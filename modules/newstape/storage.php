<?php
require_once dirname(__DIR__).'/site-editor/article.php';
require_once __DIR__.'/related.php';
require_once __DIR__.'/upload-owner.php';
require_once dirname(__DIR__,2).'/system/editor-revision.php';
function sps_news_atomic($path,$body) { sps_article_atomic($path,$body); }
function sps_news_save($old,$id,$row,$content,$relatedJson=null,$candidate=null,$post=[],$pagesLock=null) {
    if (!System::validPath($id) || ($old!==null && !System::validPath($old))) throw new RuntimeException('Некорректный идентификатор.');
    $dir=sps_data_root().'/modules/newstape';
    [, $lines]=sps_content_index_read($dir.'/list.dat');
    $ids=array_map(static fn($s)=>explode('^',$s,2)[0],$lines);
    if ($old!==$id && in_array($id,$ids,true)) throw new RuntimeException('Идентификатор уже занят.');
    $pos=$old===null ? false : array_search($old,$ids,true);
    if ($old!==null && $pos===false) throw new RuntimeException('Исходная новость уже удалена.');
    $previous=$pos===false ? [] : explode('^',$lines[$pos]);
    $fields=array_pad(explode('^',$row),16,'');
    $owner=$post['news_owner'] ?? null;
    if ($owner!==null && !sps_news_upload_owner($owner)) throw new RuntimeException('Некорректный идентификатор вложений.');
    if ($previous) {
        $fields[14]=sps_news_ref($previous);
        if ($owner!==null && !hash_equals($fields[14],$owner)) throw new RuntimeException('Форма относится к другой новости.');
    } else {
        $fields[14]=$owner ?? bin2hex(random_bytes(16));
        if (!preg_match('/^[a-f0-9]{32}$/D',$fields[14])) throw new RuntimeException('Для новой новости откройте новую форму.');
        foreach ($lines as $existing) if (sps_news_ref(explode('^',$existing))===$fields[14])
            throw new RuntimeException('Этот черновик уже опубликован. Откройте сохраненную новость.');
    }
    $fields[15]=$previous[15] ?? '';
    if ($candidate!==null && $candidate!=='') {
        if (!is_string($candidate) || !preg_match('/^[a-f0-9]{64}$/D',$candidate)) throw new RuntimeException('Неизвестный материал RSS.');
        require_once dirname(__DIR__).'/news-digest/drafts.php';
        // Lock order: news section (caller), then candidate catalog. The news row is the durable approval receipt.
        $candidateLock=fopen(sps_digest_prepare().'/write.lock','c');
        if (!$candidateLock || !flock($candidateLock,LOCK_EX)) throw new RuntimeException('Очередь согласования занята.');
        foreach ($lines as $line) if ((explode('^',$line)[15] ?? '')===$candidate) throw new RuntimeException('Из этого материала уже создана новость.');
        $item=sps_digest_ready_candidate($candidate);
        if (($post['candidate_approved'] ?? '')!=='1' || !is_string($post['rss_candidate_revision'] ?? null) ||
            !hash_equals(sps_digest_candidate_revision($item),$post['rss_candidate_revision']))
            throw new RuntimeException('Требуется актуальное явное согласование черновика.');
        // Bind provenance to the imported material, never to a model-generated or edited URL.
        $fields[6]=str_replace('^','%5E',sps_news_h($item['url']));
        $fields[15]=$candidate;
    }
    $fields[13]=$previous[13] ?? '';
    if ($relatedJson!==null) {
        $items=is_string($relatedJson)?json_decode($relatedJson,true):null;
        if (!is_array($items) || !array_is_list($items)) throw new RuntimeException('Не удалось прочитать подборку ссылок.');
        $items=sps_news_related_entries($items,sps_news_index($lines),$fields[14]);
        $fields[13]=$items?rawurlencode(json_encode($items,JSON_THROW_ON_ERROR)):'';
    }
    $line=implode('^',$fields);
    $last=$old===null?null:sps_article_decode(sps_editor_revision_file($dir.'/txt-'.$old.'.dat'));
    $document=sps_article_from_form($content,$post,$last);
    sps_article_save_row($dir,$id,$old,$line,sps_article_bytes($document),$lines,$pagesLock);
}
