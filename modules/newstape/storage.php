<?php
require_once dirname(__DIR__).'/site-editor/article.php';
require_once __DIR__.'/related.php';
function sps_news_atomic($path,$body) { sps_article_atomic($path,$body); }
function sps_news_save($old,$id,$row,$content,$relatedJson=null,$candidate=null,$post=[]) {
    if (!System::validPath($id) || ($old!==null && !System::validPath($old))) throw new RuntimeException('Некорректный идентификатор.');
    $dir=sps_data_root().'/modules/newstape';
    $lines=file($dir.'/list.dat',FILE_IGNORE_NEW_LINES);
    $ids=array_map(static fn($s)=>explode('^',$s,2)[0],$lines);
    if ($old!==$id && in_array($id,$ids,true)) throw new RuntimeException('Идентификатор уже занят.');
    $pos=$old===null ? false : array_search($old,$ids,true);
    if ($old!==null && $pos===false) throw new RuntimeException('Исходная новость уже удалена.');
    $previous=$pos===false ? [] : explode('^',$lines[$pos]);
    $fields=array_pad(explode('^',$row),16,'');
    $fields[14]=$previous ? sps_news_ref($previous) : bin2hex(random_bytes(16));
    $fields[15]=$previous[15] ?? '';
    if ($candidate!==null && $candidate!=='') {
        if (!is_string($candidate) || !preg_match('/^[a-f0-9]{64}$/D',$candidate)) throw new RuntimeException('Неизвестный материал RSS.');
        require_once dirname(__DIR__).'/news-digest/model.php';
        if (!isset(sps_digest_read()['items'][$candidate])) throw new RuntimeException('Материал RSS отсутствует.');
        foreach ($lines as $line) if ((explode('^',$line)[15] ?? '')===$candidate) throw new RuntimeException('Из этого материала уже создана новость.');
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
    $last=$old===null?null:sps_article_read($dir.'/txt-'.$old.'.dat');
    $document=sps_article_from_form($content,$post,$last);
    sps_article_save_row($dir,$id,$old,$line,sps_article_bytes($document),$lines);
}
