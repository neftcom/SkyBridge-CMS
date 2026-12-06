<?php
require_once __DIR__.'/browse.php';
require_once __DIR__.'/ai-evidence.php';
require_once dirname(__DIR__,2).'/system/ai/client.php';
require_once dirname(__DIR__,2).'/system/ai/prompts.php';
require_once dirname(__DIR__,2).'/system/core/external-receipts.php';

// Owner-only controller calls this writer. Public publication is NOT consent
// to external processing. A fresh generation invalidates previous forms.
function mod_text_library__ai_grant(PDO $db,int $edition,int $revision,string $mode,$confirmed,string $expected): void {
    mod_text_library__transaction($db);$e=mod_text_library__row($db,'edition',$edition);
    if(!$e||$e['state']!=='published'||(int)$e['revision']!==$revision||$confirmed!=='1'||!in_array($mode,['allow','deny'],true)) throw new DomainException('Edition or rights review changed.');
    $old=cms_query($db,'SELECT generation FROM mod_text_library__ai_grants WHERE edition_id=?',[$edition])->fetchColumn();
    $generation=$old===false?'none':(string)$old;
    if(!hash_equals($generation,$expected)) throw new DomainException('AI rights changed.');
    if($mode==='deny') cms_query($db,'DELETE FROM mod_text_library__ai_grants WHERE edition_id=?',[$edition]);
    else cms_query($db,'INSERT INTO mod_text_library__ai_grants(edition_id,edition_revision,generation,reviewed_at) VALUES(?,?,?,?) ON CONFLICT(edition_id) DO UPDATE SET edition_revision=excluded.edition_revision,generation=excluded.generation,reviewed_at=excluded.reviewed_at',
        [$edition,$revision,bin2hex(random_bytes(16)),time()]);
}
function mod_text_library__ai_grants(PDO $db,int $work): array {
    $out=[];
    foreach(cms_query($db,"SELECT g.edition_id,g.edition_revision,g.generation FROM mod_text_library__ai_grants g JOIN mod_text_library__editions e ON e.id=g.edition_id AND e.revision=g.edition_revision WHERE e.work_id=? AND e.state='published'",[$work]) as $r)
        $out[(int)$r['edition_id']]=['revision'=>(int)$r['edition_revision'],'generation'=>$r['generation']];
    return $out;
}
function mod_text_library__ai_target(array $m): array {
    return ['work'=>(int)$m['work']['id'],'edition'=>(int)$m['edition']['id'],'section'=>(int)$m['section']['id'],
        'section_revision'=>(int)$m['section']['revision'],'edition_revision'=>(int)$m['edition']['revision'],
        'entry_revision'=>(int)$m['readings'][0]['entry_revision']];
}
function mod_text_library__ai_scope(int $actor,int $block): string {
    return hash('sha256','text-library:'.$actor.':'.$block);
}
function mod_text_library__ai_offer(array $target,int $comparison,array $options,string $stamp): string {
    return mod_text_library__ai_hash([$target,$comparison,array_values($options),$stamp]);
}
function mod_text_library__ai_snapshot(PDO $db,array $block,array $target,int $comparison): array {
    mod_text_library__transaction($db);
    $m=mod_text_library__browse($db,['collection'=>mod_text_library__collection($block['config']['collection']??''),
        'work'=>$target['work'],'edition'=>$target['edition'],'section'=>$target['section'],
        'number'=>1,'comparison'=>$comparison,'size'=>cms_block_bounded_int($block['config']['size']??null,1,50,20),'q'=>'']);
    if($m['mode']!=='reader'||$m['comparison']!==$comparison||!$m['readings']||mod_text_library__ai_target($m)!==$target) throw new DomainException('Reading changed.');
    $options=mod_text_library__ai_options($m['readings'],mod_text_library__ai_grants($db,$target['work']));
    return ['options'=>$options,'readings'=>$m['readings']];
}
function mod_text_library__ai_row(PDO $db,int $actor,int $block,int $section,int $id): ?array {
    return cms_query($db,'SELECT * FROM mod_text_library__ai_requests WHERE id=? AND account_id=? AND block_id=? AND section_id=?',[$id,$actor,$block,$section])->fetch()?:null;
}
function mod_text_library__ai_result_model(array $row,array $target,int $comparison,array $options,array $readings): ?array {
    if((int)$row['comparison_page']!==$comparison) return null;
    try {
        $context=mod_text_library__ai_context($target,$comparison,$options,json_decode($row['selection_json'],true,16,JSON_THROW_ON_ERROR),(int)$row['text_page'],$readings);
        if(!hash_equals($row['context_sha256'],$context['hash'])) return null;
        if($row['result_json']===null) return ['question'=>$row['question'],'result'=>null];
        $saved=json_decode($row['result_json'],true,32,JSON_THROW_ON_ERROR);
        // Revalidate stored quotes against the live authorized projection.
        $raw=['supported'=>$saved['supported'],'answer'=>$saved['answer'],'sources'=>array_map(static fn($s)=>['id'=>$s['id'],'evidence'=>$s['evidence']],$saved['sources'])];
        return ['question'=>$row['question'],'result'=>mod_text_library__ai_validate($raw,$context)];
    } catch(Throwable $e) {return null;}
}
function mod_text_library__ai_action(array $block,object $user,array $post): array {
    require_once DR.'/system/core/block-actor.php';
    require_once DR.'/system/content-backup.php';
    require_once DR.'/system/core/site-section-routes.php';
    $db=cms_module_db('text-library');$actor=$user->id;$bid=(int)$block['id'];
    $current=static function()use($db,$block,$user,$actor): bool {
        return cms_block_actor_current($db,$block,$user)&&cms_content_page_scope_allowed($db,$block['page_uid'],$actor,cms_site_section_host_key());
    };
    if(($post['ai_consent']??null)!=='1'||!$current()) throw new DomainException('Consent and current account required.');
    $question=cms_plain_text($post['question']??null,8192);
    $key=$post['request_key']??null;$offer=$post['offer']??null;
    if(!cms_ai_hex($key,32)||!cms_ai_hex($offer,64)) throw new InvalidArgumentException('Invalid reading request.');
    $target=[];
    foreach(['work','edition','section','section_revision','edition_revision','entry_revision'] as $k)
        $target[$k]=mod_text_library__integer($post[$k]??null,$k==='entry_revision'?0:1);
    $comparison=mod_text_library__integer($post['comparison']??null,1);$page=mod_text_library__integer($post['text_page']??null,1);
    $locale=cms_language($post['ui_language']??null);
    if(!cms_rate_reserve('library-ai-user',(string)$actor,3,60)||!cms_rate_reserve('library-ai-block',(string)$bid,200,86400)) return ['result'=>'limit'];
    $stamp=cms_ai_permission_stamp('text-library','library-reading');$prompt=sps_ai_prompt('library-reading',$locale);
    $scope=mod_text_library__ai_scope($actor,$bid);$adapter='text-library.reading';$lock=sps_backup_lock(false);
    try {
        $params=['tlw_'.$bid=>$target['work'],'tle_'.$bid=>$target['edition'],'tls_'.$bid=>$target['section'],'tlp_'.$bid=>$comparison];
        $job=cms_transaction($db,static function(PDO $db)use($actor,$block,$current,$bid,$target,$comparison,$page,$key,$offer,$question,$post,$stamp,$prompt,$locale,$scope,$adapter): array {
            if(!$current()) throw new DomainException('Placement changed.');
            cms_ai_assert_stamp('text-library','library-reading',$stamp);
            if(!hash_equals($prompt['revision'],sps_ai_prompt('library-reading',$locale)['revision'])) throw new DomainException('Prompt changed.');
            $s=mod_text_library__ai_snapshot($db,$block,$target,$comparison);
            if(!hash_equals($offer,mod_text_library__ai_offer($target,$comparison,$s['options'],$stamp))) throw new DomainException('Source offer changed.');
            $ids=mod_text_library__ai_selection($post['source_ids']??null,$s['options']);
            $context=mod_text_library__ai_context($target,$comparison,$s['options'],$ids,$page,$s['readings']);
            $selection=json_encode($ids,JSON_THROW_ON_ERROR);
            $new=cms_query($db,'INSERT INTO mod_text_library__ai_requests(account_id,block_id,section_id,request_key,context_sha256,selection_json,text_page,comparison_page,question,created_at) VALUES(?,?,?,?,?,?,?,?,?,?) ON CONFLICT(account_id,request_key) DO NOTHING',
                [$actor,$bid,$target['section'],$key,$context['hash'],$selection,$page,$comparison,$question,time()])->rowCount()===1;
            $row=cms_query($db,'SELECT * FROM mod_text_library__ai_requests WHERE account_id=? AND request_key=?',[$actor,$key])->fetch();
            if(!$row||(int)$row['block_id']!==$bid||(int)$row['section_id']!==$target['section']||!hash_equals($row['context_sha256'],$context['hash'])||$row['question']!==$question||$row['selection_json']!==$selection) throw new DomainException('Request identity changed.');
            if($new) {
                if(cms_external_attempt_phase($db,$adapter,$scope,$key)!==null) throw new DomainException('Reading request already used.');
                cms_external_receipt_inside($db,$adapter,$scope,$key,$actor,'started',time());
            }
            return ['id'=>(int)$row['id'],'new'=>$new,'context'=>$context,'phase'=>cms_external_attempt_phase($db,$adapter,$scope,$key)];
        });
        $params['tlai_'.$bid]=$job['id'];
        if(!$job['new']) return ['result'=>match($job['phase']){'completed'=>'saved','started','claimed'=>'pending',default=>'error'},'params'=>$params];
        $guard=static function()use($db,$block,$current,$actor,$bid,$target,$comparison,$page,$job,$stamp,$prompt,$locale,$key): void {
            $check=static function(PDO $db)use($block,$current,$actor,$bid,$target,$comparison,$page,$job,$stamp,$prompt,$locale,$key): void {
                if(!$current()) throw new DomainException('Placement changed.');
                cms_ai_assert_stamp('text-library','library-reading',$stamp);
                if(!hash_equals($prompt['revision'],sps_ai_prompt('library-reading',$locale)['revision'])) throw new DomainException('Prompt changed.');
                $row=mod_text_library__ai_row($db,$actor,$bid,$target['section'],$job['id']);
                if(!$row||$row['request_key']!==$key||$row['result_json']!==null) throw new DomainException('Request changed.');
                $s=mod_text_library__ai_snapshot($db,$block,$target,$comparison);
                $c=mod_text_library__ai_context($target,$comparison,$s['options'],$job['context']['ids'],$page,$s['readings']);
                if(!hash_equals($job['context']['hash'],$c['hash'])||!hash_equals($row['context_sha256'],$c['hash'])) throw new DomainException('Authorized sources changed.');
            };
            if($db->inTransaction()) $check($db);else cms_transaction($db,$check);
        };
        try {
            cms_external_run_reserved($db,$adapter,$scope,$key,$actor,$guard,
                static fn()=>[['role'=>'system','content'=>$prompt['text']],['role'=>'user','content'=>json_encode(['question'=>$question,'materials'=>$job['context']['materials']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]],
                static fn(array $messages)=>mod_text_library__ai_validate(sps_ai_result_object(cms_ai_model('text-library','library-reading',$messages,$stamp,$guard),['supported','answer','sources']),$job['context']),
                static function(array $result)use($db,$actor,$bid,$target,$job,$adapter,$scope,$key): void {
                    if(cms_query($db,'UPDATE mod_text_library__ai_requests SET result_json=? WHERE id=? AND account_id=? AND block_id=? AND section_id=? AND result_json IS NULL',
                        [json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$job['id'],$actor,$bid,$target['section']])->rowCount()!==1) throw new DomainException('Request changed.');
                    cms_external_receipt_inside($db,$adapter,$scope,$key,$actor,'completed',time());
                },
                static function()use($db,$adapter,$scope,$key,$actor): void {
                    cms_transaction($db,static function(PDO $db)use($adapter,$scope,$key,$actor): void {
                        if(in_array(cms_external_attempt_phase($db,$adapter,$scope,$key),['started','claimed'],true)) cms_external_receipt_inside($db,$adapter,$scope,$key,$actor,'failed',time());
                    });
                });
            return ['result'=>'saved','params'=>$params];
        } catch(Throwable $e) {error_log('CMS: library AI request failed: '.get_class($e));return ['result'=>'error','params'=>$params];}
    } finally {fclose($lock);}
}
