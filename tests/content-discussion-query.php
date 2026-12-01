<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-discussion.php';
require_once dirname(__DIR__).'/system/core/content-order.php';
$from=" FROM core_content_entries e JOIN core_content_types t ON t.type_key=e.type_key
 LEFT JOIN core_content_translations tr ON tr.entry_id=e.entry_id AND tr.locale=?
 WHERE e.thread_id IS NULL AND t.enabled=1 AND e.state='published' AND e.publish_at<=? AND e.type_key=? AND e.entry_id IN (SELECT entry_id FROM core_content_members WHERE set_key=?)";
$queries=['activity'=>cms_content_order_clause(['order'=>'activity'],false)[0],'search'=>cms_content_comment_search_sql($from),
    'visible'=>'WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root('thread_id=?')).' SELECT id FROM visible ORDER BY id',
    'position'=>'WITH RECURSIVE '.cms_content_comment_tree(cms_content_comment_root('thread_id=?')).' SELECT count(*) FROM visible WHERE id<=?',
    'list'=>cms_content_comment_list_sql(),
    'stats'=>cms_content_reply_stats_sql('?,?'),'parent'=>cms_content_parent_visible_sql(),'admin'=>cms_content_admin_replies_sql(),
    'queue_pending'=>cms_content_moderation_query('pending','forum'),
    'queue_hidden'=>cms_content_moderation_query('hidden',''),
    'page_numbers'=>array_map(static fn($n)=>cms_content_comment_number($n,2),[1,2,3,4,5])];
foreach(['draft','bad'] as $bad) {
    try {cms_content_moderation_query($bad);throw new LogicException('Invalid state accepted');}
    catch(InvalidArgumentException $e){}
}
try {cms_content_moderation_query('pending',"forum' OR 1=1");throw new LogicException('Invalid type accepted');}
catch(InvalidArgumentException $e){}
echo json_encode($queries,JSON_THROW_ON_ERROR);
