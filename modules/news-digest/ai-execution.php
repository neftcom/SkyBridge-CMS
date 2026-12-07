<?php
require_once dirname(__DIR__,2).'/system/core/external-receipts.php';
// Candidate data remains with the digest. A pointer binds the exact input
// context to a shared journal attempt; no second status/lease or score.lock.
function sps_digest_ai_meta(array $state,string $stage,?array $context=null): array {
    if (!in_array($stage,['selection','draft'],true)) throw new InvalidArgumentException('Invalid digest stage.');
    $selection=sps_ai_prompt('digest');
    $context??=sps_digest_queue_context(cms_db(),$state);
    return ['profile'=>sps_digest_profile($state['topics'],$selection,$state),
        'prompt'=>$stage==='selection'?$selection:sps_ai_prompt('digest-draft')]+$context;
}
function sps_digest_ai_context(array $state,string $id,string $stage,array $meta,?string $stamp): ?string {
    $item=$state['items'][$id]??null;
    if (!$item||!empty($item['dismissed'])||isset($meta['receipts'][$id])||isset($meta['blocked'][$id])||
        sps_digest_filter_issue($item,$state)!==null||!sps_digest_ai_allowed($item,$state)) return null;
    $manual=sps_digest_manual($item);$current=($item['review']['profile']??'')===$meta['profile'];
    if ($stage==='selection') {
        if (!$state['topics']||$manual||$current) return null;
    } elseif ($stage==='draft') {
        if ((!$manual&&(!$current||!sps_digest_review_supported($item)))||
            sps_digest_draft_current($item,$state,$meta['profile'],$meta['prompt']['revision'])) return null;
    } else throw new InvalidArgumentException('Invalid digest stage.');
    return hash('sha256',json_encode([$stage,$id,sps_digest_source_revision($item),sps_digest_evidence($item),
        $meta['profile'],$meta['prompt']['revision'],$stamp,$state['settings_epoch']??'',$item['ai_generation']??null],JSON_THROW_ON_ERROR));
}
function sps_digest_ai_pointer(array $item,string $stage): ?array {
    $p=$item['ai_attempts'][$stage]??null;
    if ($p===null) return null;
    if (!is_array($p)||!cms_core_event_detail_id($p['context']??null,64)||!cms_core_event_detail_id($p['attempt']??null))
        throw new RuntimeException('Invalid digest attempt pointer.');
    return $p;
}
function sps_digest_ai_abandon_inside(PDO $db,string $id,string $stage,array $pointer): void {
    $adapter='news-digest.'.$stage;
    if (in_array(cms_external_attempt_phase($db,$adapter,$id,$pointer['attempt']),['started','claimed'],true))
        cms_external_receipt_inside($db,$adapter,$id,$pointer['attempt'],null,'abandoned',time());
}
function sps_digest_ai_retry(string $id,string $stage,string $attempt): void {
    cms_content_import_hash($id);
    if (!in_array($stage,['selection','draft'],true)||!cms_core_event_detail_id($attempt))
        throw new InvalidArgumentException('Invalid retry identity.');
    sps_digest_change(static function(array &$state, PDO $db) use($id,$stage,$attempt): void {
        $item=$state['items'][$id]??null;
        $p=$item?sps_digest_ai_pointer($item,$stage):null;
        if (!$p||$p['attempt']!==$attempt||!empty($item['dismissed'])||isset(sps_digest_receipts(null,[$id])[$id]))
            throw new DomainException('Digest attempt changed or unavailable.');
        sps_digest_ai_abandon_inside($db,$id,$stage,$p);
        unset($state['items'][$id]['ai_attempts'][$stage]);
        if (!$state['items'][$id]['ai_attempts']) unset($state['items'][$id]['ai_attempts']);
    },null,[$id]);
}
function sps_digest_ai_require(array $state,array $job,?array $context=null): void {
    if ($job['stamp']!==null) cms_ai_assert_stamp('news-digest',$job['stage'],$job['stamp']);
    $p=sps_digest_ai_pointer($state['items'][$job['id']]??[],$job['stage']);
    if ($p!==['context'=>$job['context'],'attempt'=>$job['attempt']]||
        sps_digest_ai_context($state,$job['id'],$job['stage'],sps_digest_ai_meta($state,$job['stage'],$context),$job['stamp'])!==$job['context'])
        throw new RuntimeException('Источник, темы, полномочия или промт изменились. Результат не сохранен.');
}
function sps_digest_ai_next(string $stage,?callable $transport=null,?string $target=null,?PDO $db=null): ?string {
    if ($target!==null) cms_content_import_hash($target);
    $db??=cms_db();$adapter='news-digest.'.$stage;
    if ($db->inTransaction()) throw new LogicException('Digest execution requires an idle database.');
    // One writer snapshot selects and reserves a candidate. Concurrent
    // workers can process different candidates, never the same input twice.
    $meta=null;$selectedStamp=null;
    $select=static function(PDO $db,array $head)use($stage,$transport,$target,&$meta,&$selectedStamp): array {
        $meta=sps_digest_ai_meta($head,$stage,sps_digest_queue_context($db,$head));
        foreach(sps_digest_items($db,$head,$target===null?null:[$target]) as $id=>$item) {
            $head['items']=[$id=>$item];
            if(sps_digest_ai_context($head,$id,$stage,$meta,null)===null) continue;
            $selectedStamp=$transport===null?cms_ai_permission_stamp('news-digest',$stage):null;
            $context=sps_digest_ai_context($head,$id,$stage,$meta,$selectedStamp);$p=sps_digest_ai_pointer($item,$stage);
            if($p&&$p['context']===$context) continue;
            return [$id];
        }
        return [];
    };
    $job=sps_digest_change(static function(array &$state, PDO $db) use($stage,$adapter,&$meta,&$selectedStamp): ?array {
        $candidates=$state['items'];
        foreach($candidates as $id=>$item) {
            if (sps_digest_ai_context($state,$id,$stage,$meta,null)===null) continue;
            $stamp=$selectedStamp;
            $context=sps_digest_ai_context($state,$id,$stage,$meta,$stamp);
            $previous=sps_digest_ai_pointer($item,$stage);
            if ($previous&&$previous['context']===$context) continue;
            if ($previous) sps_digest_ai_abandon_inside($db,$id,$stage,$previous);
            $attempt=bin2hex(random_bytes(16));
            $state['items'][$id]['ai_attempts'][$stage]=['context'=>$context,'attempt'=>$attempt];
            cms_external_receipt_inside($db,$adapter,$id,$attempt,null,'started',time());
            return ['id'=>$id,'stage'=>$stage,'context'=>$context,'attempt'=>$attempt,'stamp'=>$stamp,
                'item'=>$item,'settings'=>array_diff_key($state,['items'=>true]),'prompt'=>$meta['prompt']];
        }
        return null;
    },$db,$select);
    if ($job===null) return null;
    $id=$job['id'];$attempt=$job['attempt'];$dispatched=false;$returned=false;
    // Generic authorization is cheap; the complete candidate context is
    // read once immediately before actual I/O and once in the writer.
    $guard=static function() use($job): void {
        if ($job['stamp']!==null) cms_ai_assert_stamp('news-digest',$job['stage'],$job['stamp']);
    };
    $send=static function(array $messages) use($db,$transport,$job,&$dispatched): string {
        $snapshot=sps_digest_candidate_snapshot($db,$job['id']);
        sps_digest_ai_require($snapshot['state'],$job,$snapshot['context']);$dispatched=true;
        if ($transport!==null) return $transport($messages);
        return match($job['stage']) {
            'selection'=>cms_ai_model('news-digest','selection',$messages,$job['stamp']),
            'draft'=>cms_ai_model('news-digest','draft',$messages,$job['stamp']),
            default=>throw new LogicException('Unknown digest AI task.')
        };
    };
    return cms_external_run_reserved($db,$adapter,$id,$attempt,null,$guard,static fn()=>null,
        static function() use($job,$send,&$returned) {
            $state=$job['settings'];
            $result=$job['stage']==='selection'?sps_digest_ai($state['topics'],$job['item'],$send,$job['prompt'],$state):
                sps_digest_draft_ai($job['item'],$send,$job['prompt']);
            $returned=true;return $result;
        },
        static function(array $result) use($db,$job,$adapter,$id,$stage,$attempt): string {
            return sps_digest_change(static function(array &$state, PDO $db) use($job,$result,$adapter,$id,$stage,$attempt): string {
                sps_digest_ai_require($state,$job,sps_digest_queue_context($db,$state));
                if ($stage==='selection') {$state['items'][$id]['review']=$result;unset($state['items'][$id]['draft']);}
                else $state['items'][$id]['draft']=$result;
                $state['items'][$id]['ai_generation']=bin2hex(random_bytes(16));
                unset($state['items'][$id]['ai_attempts'][$stage]);
                if (!$state['items'][$id]['ai_attempts']) unset($state['items'][$id]['ai_attempts']);
                cms_external_receipt_inside($db,$adapter,$id,$attempt,null,'completed',time());
                return $job['item']['title'];
            },$db,[$id]);
        },
        static function() use($db,$id,$stage,$attempt,$adapter,&$dispatched,&$returned): void {
            // An unconfirmed model invocation remains claimed. A new
            // automatic run cannot repeat it; the owner may confirm retry.
            if ($dispatched&&!$returned) return;
            sps_digest_change(static function(array &$state, PDO $db) use($id,$stage,$attempt,$adapter): void {
                $p=sps_digest_ai_pointer($state['items'][$id]??[],$stage);
                if (($p['attempt']??null)===$attempt&&in_array(cms_external_attempt_phase($db,$adapter,$id,$attempt),['started','claimed'],true))
                    cms_external_receipt_inside($db,$adapter,$id,$attempt,null,'cancelled',time());
            },$db,[$id]);
        });
}

// A crash before claim leaves no network ambiguity; clear that exact
// reservation only after the common journal CAS. Claimed pointers remain.
function sps_digest_recover_unclaimed(int $now,int $cutoff): int {
    return sps_digest_change(static function(array &$state,PDO $db) use($now,$cutoff): int {
        $n=0;
        foreach($state['items'] as $id=>&$item) {
            foreach(['selection','draft'] as $stage) {
                $p=sps_digest_ai_pointer($item,$stage);
                if ($p!==null&&cms_external_expire_unclaimed_inside($db,'news-digest.'.$stage,$id,$p['attempt'],null,$now,$cutoff)) {
                    unset($item['ai_attempts'][$stage]);++$n;
                }
            }
            if (isset($item['ai_attempts'])&&!$item['ai_attempts']) unset($item['ai_attempts']);
        }
        unset($item);return $n;
    },null,static function(PDO $db,array $head): array {
        $ids=[];foreach(cms_store_digest_items($db,sps_digest_address()) as $id=>$item)
            if(!empty($item['ai_attempts'])||(($item['kind']??'')==='telegram-news'&&!sps_digest_ai_allowed($item,$head))) $ids[]=$id;
        return $ids;
    });
}
