<?php
require_once dirname(__DIR__,2).'/system/core/block-actions.php';
require_once dirname(__DIR__,2).'/system/core/block-actor.php';
function cms_forum_db(): PDO {return cms_module_db('forum');}
function cms_forum_topic(PDO $db,string $board,int $id): ?array {
    return cms_query($db,"SELECT t.*,a.login AS author FROM mod_forum__topics t LEFT JOIN core_accounts a ON a.id=t.account_id WHERE board_key=? AND t.id=? AND t.state='public'",[$board,$id])->fetch()?:null;
}
function cms_forum_slice(PDO $db,string $board,int $topic,int $number,int $size): array {
    if ($topic) {
        $count="SELECT count(*) FROM mod_forum__replies WHERE topic_id=? AND state='public'";
        $sql="SELECT r.*,a.login AS author FROM mod_forum__replies r LEFT JOIN core_accounts a ON a.id=r.account_id WHERE r.topic_id=? AND r.state='public' ORDER BY r.id";
        $key=$topic;
    } else {
        $count="SELECT count(*) FROM mod_forum__topics WHERE board_key=? AND state='public'";
        $sql="SELECT t.*,a.login AS author,(SELECT count(*) FROM mod_forum__replies r WHERE r.topic_id=t.id AND r.state='public') AS replies FROM mod_forum__topics t LEFT JOIN core_accounts a ON a.id=t.account_id WHERE t.board_key=? AND t.state='public' ORDER BY t.id DESC";
        $key=$board;
    }
    $total=(int)cms_query($db,$count,[$key])->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=max(1,min($number,$pages));
    $rows=cms_query($db,$sql.' LIMIT ? OFFSET ?',[$key,$size,($number-1)*$size])->fetchAll();
    foreach($rows as &$row) $row['date']=gmdate('Y-m-d H:i',(int)$row['created_at']).' UTC';
    unset($row);return ['items'=>$rows,'number'=>$number,'pages'=>$pages];
}
function cms_forum_submit(array $block,object $user,string $action,array $post): array {
    if (!in_array($action,['forum_topic','forum_reply'],true)) throw new InvalidArgumentException('Unknown action.');
    $c=$block['config'];$board=cms_block_slug($c['board']);
    $body=cms_plain_text($post['body']??null,65536);
    $locale=cms_locale();$state=$c['moderate']?'pending':'public';
    if (!cms_rate_reserve('forum-account',(string)$user->id,6,60)) return ['result'=>'limit'];
    $db=cms_forum_db();
    return cms_transaction($db,static function(PDO $db) use($block,$user,$action,$post,$board,$body,$locale,$state) {
    $topic=0;
    if (!cms_block_actor_current($db,$block,$user)) return ['result'=>'unavailable'];
    // Shared board scopes must not bypass pre-moderation via another placement.
    foreach(cms_query($db,"SELECT config_json FROM core_page_blocks WHERE module_id='forum' AND scope_key=? AND enabled=1",[$board]) as $placement) {
        $cfg=json_decode($placement['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!empty($cfg['moderate'])) {$state='pending';break;}
    }
    if ($action==='forum_topic') {
        $title=cms_plain_text($post['title']??null,1024);
        cms_query($db,'INSERT INTO mod_forum__topics(board_key,account_id,title,body,locale,state,created_at) VALUES(?,?,?,?,?,?,?)',[$board,$user->id,$title,$body,$locale,$state,time()]);
        $topic=(int)$db->lastInsertId();
        if ($state==='pending') $topic=0;
    } else {
        $topic=cms_block_int($post['topic']??null,1);
        // Conditional insert rechecks current board and publication/lock state.
        if (cms_query($db,"INSERT INTO mod_forum__replies(topic_id,account_id,body,locale,state,created_at) SELECT id,?,?,?,?,? FROM mod_forum__topics WHERE id=? AND board_key=? AND state='public' AND closed=0",[$user->id,$body,$locale,$state,time(),$topic,$board])->rowCount()!==1)
            throw new DomainException('Topic unavailable.');
    }
    return ['result'=>$state==='pending'?'pending':'saved','params'=>['ft_'.$block['id']=>$topic]];
    });
}
function cms_forum_moderate(array $post): void {
    $kind=$post['kind']??null;$id=cms_block_int($post['record']??null,1);$revision=cms_block_int($post['revision']??null,1);
    $state=$post['state']??null;
    if (!in_array($kind,['topic','reply'],true)||!in_array($state,['pending','public','hidden'],true)) throw new InvalidArgumentException('Invalid moderation.');
    $db=cms_forum_db();
    if ($kind==='topic') {
        $q=cms_query($db,'UPDATE mod_forum__topics SET state=?,closed=?,revision=revision+1 WHERE id=? AND revision=?',[$state,isset($post['closed'])?1:0,$id,$revision]);
    } else {
        $q=cms_query($db,'UPDATE mod_forum__replies SET state=?,revision=revision+1 WHERE id=? AND revision=?',[$state,$id,$revision]);
    }
    if ($q->rowCount()!==1) throw new DomainException('Record changed.');
}
function cms_forum_moderation(string $state,int $number): array {
    if (!in_array($state,['pending','public','hidden'],true)) $state='pending';
    $db=cms_forum_db();$size=40;
    $count=(int)cms_query($db,'SELECT (SELECT count(*) FROM mod_forum__topics WHERE state=?)+(SELECT count(*) FROM mod_forum__replies WHERE state=?)',[$state,$state])->fetchColumn();
    $pages=max(1,(int)ceil($count/$size));$number=min(max(1,$number),$pages);
    $sql="SELECT 'topic' AS kind,t.id,t.board_key,t.title,t.body,t.locale,t.closed,t.state,t.revision,t.created_at,a.login AS author FROM mod_forum__topics t LEFT JOIN core_accounts a ON a.id=t.account_id WHERE t.state=?
      UNION ALL SELECT 'reply',r.id,t.board_key,t.title,r.body,r.locale,0,r.state,r.revision,r.created_at,a.login FROM mod_forum__replies r JOIN mod_forum__topics t ON t.id=r.topic_id LEFT JOIN core_accounts a ON a.id=r.account_id WHERE r.state=? ORDER BY created_at DESC,kind,id DESC LIMIT ? OFFSET ?";
    $rows=cms_query($db,$sql,[$state,$state,$size,($number-1)*$size])->fetchAll();
    return ['items'=>$rows,'state'=>$state,'number'=>$number,'pages'=>$pages];
}
