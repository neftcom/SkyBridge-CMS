<?php
require_once __DIR__.'/search-text.php';
require_once __DIR__.'/content-values.php';
require_once __DIR__.'/output-format.php';
// Bounded request-local memo of the pure Unicode match. Identical titles or
// translations need folding only once; never retain an authorization result.
function cms_content_title_match(string $title,string $needle,array &$memo,int &$bytes): bool {
    $key='t:'.$title;
    if(isset($memo[$key])) return $memo[$key];
    $match=str_contains(cms_search_title_fold($title),$needle);
    if(count($memo)<256&&strlen($key)<=4096&&$bytes+strlen($key)<=131072) {
        $memo[$key]=$match;$bytes+=strlen($key);
    }
    return $match;
}
// Protected readers supply an already scoped, uniquely ordered projection.
// Match in the shared Unicode implementation, not a database collation/UDF.
function cms_content_title_rows(PDO $db,iterable $rows,string $needle): iterable {
    $memo=[];$bytes=0;
    foreach(cms_content_read_batches($rows,192) as $batch) {
        $matched=[];$pending=[];
        foreach($batch as $row) {
            $id=$row['entry_id'];
            if(str_contains($id,$needle)||cms_content_title_match($row['title'],$needle,$memo,$bytes)) $matched[$id]=true;
            else $pending[]=$id;
        }
        if($pending) {
            $sql='SELECT entry_id,title FROM core_content_translations WHERE entry_id IN ('.implode(',',array_fill(0,count($pending),'?')).')';
            foreach(cms_query($db,$sql,$pending) as $row)
                if(!isset($matched[$row['entry_id']])&&cms_content_title_match($row['title'],$needle,$memo,$bytes)) $matched[$row['entry_id']]=true;
        }
        foreach($batch as $row) if(isset($matched[$row['entry_id']])) yield $row;
    }
}
function cms_content_title_page(PDO $db,string $q,string $select,string $from,array $args,string $order,int $number,int $size): array {
    $sql='SELECT '.$select.$from.' ORDER BY '.$order;
    if($q==='') return cms_query_page($db,'SELECT count(*)'.$from,$sql.' LIMIT ? OFFSET ?',$args,$number,$size);
    $needle=cms_search_title_fold($q);
    $read=static function(PDO $db) use($sql,$args,$needle,$number,$size): array {
        $rows=cms_query($db,$sql,$args);
        try {
            $page=cms_iterable_pages(cms_content_title_rows($db,$rows,$needle),[['number'=>max(1,$number),'size'=>$size]],$total)[0];
            return ['items'=>$page['items'],'total'=>$total,'pages'=>$page['pages'],'number'=>$page['number']];
        } finally {$rows->closeCursor();}
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
