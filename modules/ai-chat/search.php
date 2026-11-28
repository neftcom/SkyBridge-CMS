<?php
require_once __DIR__.'/format.php';
// Literal UTF-8 substring, not SQL wildcard or FTS syntax. Search is private,
// scoped to a single active membership and its history visibility boundary.
function cms_chat_search_term($value): string {
    return cms_plain_text($value,PHP_INT_MAX);
}
function cms_chat_search_sql(): array {
    $from=' FROM mod_ai_chat__messages x WHERE x.chat_id=? AND x.id>? AND instr(x.body,?)>0';
    return ['count'=>'SELECT count(*)'.$from,
        'items'=>"SELECT x.id,x.kind,x.body,x.locale,x.created_at,
            (SELECT login FROM core_accounts WHERE id=x.sender_id) AS author".$from.' ORDER BY x.id DESC LIMIT ? OFFSET ?'];
}
function cms_chat_search(PDO $db,string $chat,int $actor,$term,int $page,int $size): array {
    if (!$db->inTransaction()) throw new LogicException('Chat read snapshot required.');
    $m=cms_chat_require_member($db,$chat,$actor);
    $term=cms_chat_search_term($term);
    if ($size<1||$page<1) throw new InvalidArgumentException('Invalid search page.');
    $sql=cms_chat_search_sql();$args=[$chat,(int)$m['visible_after'],$term];
    $total=(int)cms_query($db,$sql['count'],$args)->fetchColumn();
    $pages=max(1,intdiv(max(0,$total-1),$size)+1);$number=min($page,$pages);
    $items=cms_query($db,$sql['items'],[...$args,$size,($number-1)*$size])->fetchAll();
    return compact('items','total','pages','number','term');
}
// Resolve the history page at read time: a search hit does not go stale merely
// because another message arrives before the user follows its link.
function cms_chat_history_target(PDO $db,string $chat,int $actor,int $target,int $size): ?int {
    if (!$db->inTransaction()) throw new LogicException('Chat read snapshot required.');
    $m=cms_chat_require_member($db,$chat,$actor);
    if ($target<1||$size<1||$target<=(int)$m['visible_after']) return null;
    if (cms_query($db,'SELECT 1 FROM mod_ai_chat__messages WHERE chat_id=? AND id=?',[$chat,$target])->fetchColumn()===false) return null;
    $newer=(int)cms_query($db,'SELECT count(*) FROM mod_ai_chat__messages WHERE chat_id=? AND id>?',[$chat,$target])->fetchColumn();
    return intdiv($newer,$size)+1;
}
