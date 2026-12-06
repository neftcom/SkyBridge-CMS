<?php
require_once dirname(__DIR__,2).'/system/core/query-page.php';
require_once dirname(__DIR__,2).'/system/core/conversation-blocks.php';
// Callers establish the authorized scope and bind fixed SQL. This helper
// neither admits an actor nor changes a stored job's status.
function cms_chat_history_page(PDO $db,string $countSql,string $rowsSql,array $args,int $page,int $size,string $jobClock,?array $rowArgs=null,bool $privateBlocks=false): array {
    $result=cms_query_page($db,$countSql,$rowsSql,$args,$page,$size,$rowArgs);
    $cutoff=time()-180;
    foreach($result['items'] as &$row) {
        if ($row['job_status']==='pending'&&(int)$row[$jobClock]<$cutoff) $row['job_status']='error';
        $row['blocks']=$privateBlocks&&isset($row['blocks_json'])&&$row['kind']==='assistant'?cms_conversation_blocks_decode($row['blocks_json']):[];
        unset($row['blocks_json']);
    }
    unset($row);
    return ['items'=>array_reverse($result['items']),'pages'=>$result['pages'],'number'=>$result['number']];
}
