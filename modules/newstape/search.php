<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/core/site-editor/article.php';
require dirname(__DIR__,2).'/system/global.dat';
Module::guardHttp(__FILE__,$status);
require_once __DIR__.'/related.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($status!=='admin') {http_response_code(403);exit;}

$query=trim(is_string($_GET['q'] ?? null)?$_GET['q']:'');
$terms=preg_split('/\s+/u',str_replace(['ё','Ё'],['е','Е'],$query),-1,PREG_SPLIT_NO_EMPTY);
$matchesText=static function($text) use($terms) {
    $text=str_replace(['ё','Ё'],['е','Е'],$text);
    foreach ($terms as $term) if (!preg_match('~'.preg_quote($term,'~').'~iu',$text)) return false;
    return true;
};
$offset=max(0,(int)($_GET['offset'] ?? 0));
$external=($_GET['scope'] ?? '')==='external';
$items=[];
if ($external) {
    require_once dirname(__DIR__).'/news-digest/model.php';
    foreach (array_reverse(sps_digest_read()['items'],true) as $row) {
        if (!$row['published'] || !$matchesText($row['title'].' '.$row['excerpt'].' '.($row['note'] ?? '').' '.$row['url'])) continue;
        if ($offset>0) {--$offset;continue;}
        $items[]=['url'=>$row['url'],'title'=>$row['title'],'date'=>$row['date']];
        if (count($items)>12) break;
    }
} else {
    $rows=sps_news_index(array_reverse(cms_record_lines(sps_data_root().'/modules/newstape/list.dat',FILE_IGNORE_NEW_LINES) ?: []));
    foreach ($rows as $ref=>$row) {
        if ($ref===($_GET['self'] ?? '')) continue;
        $text=$row['title'].' '.$row['date'];
        if ($terms) {
            $path=sps_data_root().'/modules/newstape/txt-'.$row['id'].'.dat';
            if (cms_record_is_file($path)) {
                $article=sps_article_read($path);
                $text.=' '.sps_article_plain($article['source_html']).' '.$article['summary'].' '.$article['seo']['phrase'];
            }
            if (!$matchesText($text)) continue;
        }
        if ($offset>0) {--$offset;continue;}
        $items[]=['ref'=>$ref,'title'=>$row['title'],'date'=>$row['date']];
        if (count($items)>12) break;
    }
}
echo json_encode(['items'=>array_slice($items,0,12),'more'=>count($items)>12],JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE);
