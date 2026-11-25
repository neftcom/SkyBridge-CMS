<?php
// The same literal Unicode search and pagination for the list and search views.
function sps_admin_page_query($query): string {
    if (!is_string($query) || !preg_match('//u',$query) || preg_match('/[\x00-\x1f\x7f]/',$query)) return '';
    return trim($query);
}
function sps_admin_page_match(object $page,string $query): bool {
    if ($query==='') return true;
    foreach (['name','title','keywords','description','id'] as $field) {
        $value=html_entity_decode((string)($page->$field ?? ''),ENT_QUOTES|ENT_HTML5,'UTF-8');
        if (preg_match('~'.preg_quote($query,'~').'~iu',$value)===1) return true;
    }
    return false;
}
function sps_admin_page_slice(array $items,$requested,int $perPage=50): array {
    if ($perPage<1) throw new InvalidArgumentException('Некорректный размер страницы.');
    $pages=max(1,(int)ceil(count($items)/$perPage));
    $page=(is_string($requested)||is_int($requested))?filter_var($requested,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;
    $page=min($pages,$page===false?1:$page);
    return ['page'=>$page,'pages'=>$pages,'count'=>count($items),'items'=>array_slice($items,($page-1)*$perPage,$perPage)];
}
function sps_admin_page_list_url(string $query='',int $page=1): string {
    $args=[];
    if ($query!=='') $args['q']=$query;
    if ($page>1) $args['nom_page']=$page;
    return 'pages.php'.($args?'?'.http_build_query($args,'','&',PHP_QUERY_RFC3986):'').'#page-visibility';
}
