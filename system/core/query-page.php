<?php
// Internal format-neutral pagination. The owning reader establishes its
// authorized scope before counting or selecting rows. No request supplies SQL.
function cms_page_window(int $total,int $number,int $size): array {
    if ($total<0||$size<1) throw new InvalidArgumentException('Invalid page size or total.');
    $pages=$total===0?1:intdiv($total-1,$size)+1;
    $number=max(1,min($number,$pages));
    return ['total'=>$total,'number'=>$number,'pages'=>$pages,'offset'=>($number-1)*$size,'size'=>$size];
}
function cms_page_number_at(int $position,int $size): int {
    if ($position<1||$size<1) throw new InvalidArgumentException('Invalid page position.');
    return intdiv($position-1,$size)+1;
}
function cms_array_page(array $rows,int $number,int $size,bool $preserveKeys=false): array {
    $w=cms_page_window(count($rows),$number,$size);
    return ['items'=>array_slice($rows,$w['offset'],$size,$preserveKeys),'total'=>$w['total'],'pages'=>$w['pages'],'number'=>$w['number']];
}
// Count and result queries are trusted fixed projections of the same scope.
// The result query has final bound LIMIT/OFFSET parameters. Preserve an outer
// transaction (including a chat's live membership check); otherwise use one
// read snapshot for the count and rows. No result or permission cache.
function cms_query_page(PDO $db,string $countSql,string $rowsSql,array $args,int $number,int $size,?array $rowArgs=null,int $fetchMode=PDO::FETCH_ASSOC): array {
    if ($size<1) throw new InvalidArgumentException('Invalid page size.');
    $read=static function(PDO $db) use($countSql,$rowsSql,$args,$number,$size,$rowArgs,$fetchMode): array {
        $w=cms_page_window((int)cms_query($db,$countSql,$args)->fetchColumn(),$number,$size);
        $items=$w['total']===0?[]:cms_query($db,$rowsSql,[...($rowArgs??$args),$size,$w['offset']])->fetchAll($fetchMode);
        return ['items'=>$items,'total'=>$w['total'],'pages'=>$w['pages'],'number'=>$w['number']];
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
