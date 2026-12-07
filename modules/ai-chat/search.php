<?php
require_once __DIR__.'/format.php';
require_once dirname(__DIR__,2).'/system/core/query-page.php';
require_once dirname(__DIR__,2).'/system/database/adapter.php';
// Literal UTF-8 substring, not SQL wildcard or FTS syntax. Search is private,
// scoped to a single active membership and its history visibility boundary.
function cms_chat_search_term($value): string {
    return cms_plain_text($value,PHP_INT_MAX);
}
function cms_chat_search_sql(?PDO $db=null): array {
    $from=" FROM mod_ai_chat__messages x WHERE x.chat_id=? AND x.domain='member' AND x.id>? AND ".cms_database_contains_sql($db,'x.body');
    return ['count'=>'SELECT count(*)'.$from,
        'items'=>"SELECT x.id,x.kind,x.body,x.locale,x.created_at,
            (SELECT login FROM core_accounts WHERE id=x.sender_id) AS author".$from.' ORDER BY x.id DESC LIMIT ? OFFSET ?'];
}
function cms_chat_search(PDO $db,string $chat,int $actor,$term,int $page,int $size): array {
    if (!$db->inTransaction()) throw new LogicException('Chat read snapshot required.');
    $m=cms_chat_require_member($db,$chat,$actor);
    $term=cms_chat_search_term($term);
    if ($size<1||$page<1) throw new InvalidArgumentException('Invalid search page.');
    $sql=cms_chat_search_sql($db);$args=[$chat,(int)$m['visible_after'],$term];
    return cms_query_page($db,$sql['count'],$sql['items'],$args,$page,$size)+['term'=>$term];
}
function cms_chat_search_links(array $search,string $path,int $blockId,string $chat,string $language): array {
    $query=['ch_'.$blockId=>$chat,'lang'=>$language];
    $url=static fn(array $params)=>$path.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    $search['back_url']=$url($query).'#block-'.$blockId;
    foreach ($search['items'] as $index=>$hit) {
        $message=(int)$hit['id'];
        $search['items'][$index]['href']=$url($query+['cm_'.$blockId=>$message]).'#chat-'.$blockId.'-'.$message;
    }
    return $search;
}
// Resolve the history page at read time: a search hit does not go stale merely
// because another message arrives before the user follows its link.
function cms_chat_history_target(PDO $db,string $chat,int $actor,int $target,int $size): ?int {
    if (!$db->inTransaction()) throw new LogicException('Chat read snapshot required.');
    $m=cms_chat_require_member($db,$chat,$actor);
    if ($target<1||$size<1||$target<=(int)$m['visible_after']) return null;
    if (cms_query($db,'SELECT 1 FROM mod_ai_chat__messages WHERE chat_id=? AND id=?',[$chat,$target])->fetchColumn()===false) return null;
    $newer=(int)cms_query($db,'SELECT count(*) FROM mod_ai_chat__messages WHERE chat_id=? AND id>?',[$chat,$target])->fetchColumn();
    return cms_page_number_at($newer+1,$size);
}
