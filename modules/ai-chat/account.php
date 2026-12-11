<?php
// SPDX-License-Identifier: MIT
if(!defined('DR')) {http_response_code(404);exit;}
require_once __DIR__.'/model.php';
return static function(PDO $db,object $user,object $config,string $section,int $page): array {
    if($section==='chats') {
        $links=cms_account_chat_links($db,$user,$config);
        return ['links'=>$links,'empty'=>$links?'':cms_t('account_chat_unavailable')];
    }
    if($section!=='analytics') throw new DomainException('Unknown chat section.');
    [$scope,$args]=cms_access_resource_scope('module.ai-chat.interact',$user->id);
    $now=time();$week=$now-7*86400;$month=$now-30*86400;
    // The visibility cursor also applies after the owner clears a thread.
    $row=cms_query($db,"$scope SELECT count(CASE WHEN x.kind='user' AND x.created_at>=? THEN 1 END) AS week_sent,
        count(CASE WHEN x.kind='assistant' AND x.created_at>=? THEN 1 END) AS week_replies,
        count(CASE WHEN x.kind='user' AND x.created_at>=? THEN 1 END) AS month_sent,
        count(CASE WHEN x.kind='assistant' AND x.created_at>=? THEN 1 END) AS month_replies,
        count(CASE WHEN x.kind='user' THEN 1 END) AS all_sent,count(CASE WHEN x.kind='assistant' THEN 1 END) AS all_replies
        FROM eligible e JOIN core_chat_members m ON m.account_id=e.account_id AND m.private_account=e.account_id AND m.state='active'
        JOIN mod_ai_chat__conversations c ON c.chat_id=m.chat_id AND c.kind='ai' AND c.domain='member'
        JOIN mod_ai_chat__messages x ON x.chat_id=c.chat_id AND x.domain='member' AND x.id>m.visible_after
        WHERE x.kind='assistant' OR x.sender_id=e.account_id",[...$args,$week,$week,$month,$month])->fetch();
    $t=static fn(string $k): string=>cms_mt('ai-chat','account_'.$k);
    $rows=[];
    foreach(['week','month','all'] as $key) $rows[]=[$t($key),(string)$row[$key.'_sent'],(string)$row[$key.'_replies']];
    return ['columns'=>[$t('period'),$t('sent'),$t('replies')],'rows'=>$rows];
};
