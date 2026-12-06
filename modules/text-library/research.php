<?php
require_once __DIR__.'/research-read.php';
require_once __DIR__.'/research-format.php';
require_once dirname(__DIR__,2).'/system/ai/core-api.php';

function mod_text_library__study_offer(array $block,string $origin,string $stamp): string {
    return mod_text_library__ai_hash([(int)$block['id'],(int)$block['revision'],$origin,$stamp]);
}
function mod_text_library__study_receipt_scope(array $row): string {
    return hash('sha256','text-library.research:'.$row['account_id'].':'.$row['id']);
}
function mod_text_library__study_phase(PDO $db,array $row): ?string {
    return $row['attempt_key']===null?null:cms_external_attempt_phase($db,'text-library.research',mod_text_library__study_receipt_scope($row),$row['attempt_key']);
}
function mod_text_library__study_context(PDO $db,array $row): ?array {
    if($row['last_read_json']===null) return null;
    $node=json_decode($row['last_read_json'],true,16,JSON_THROW_ON_ERROR);
    if(($node['input']['study']??null)!==(int)$row['id']) throw new DomainException('Invalid checkpoint identity.');
    $result=mod_text_library__research_dispatch($db,$row,$node['operation'],$node['input']);
    if(!hash_equals($row['last_read_sha256'],mod_text_library__ai_hash($result))) throw new DomainException('Research checkpoint changed; start a new study.');
    return ['operation'=>$node['operation'],'result'=>$result];
}
function mod_text_library__finding_model(PDO $db,array $study,array $row): ?array {
    try {
        $r=mod_text_library__research_read($db,$study,(int)$row['section_id'],$row['source_token'],(int)$row['text_page']);
        $a=(int)$row['quote_start'];$b=(int)$row['quote_end'];
        if($a<$r['start']||$b>$r['end']||$b<=$a||substr($r['text'],$a-$r['start'],$b-$a)!==$row['evidence']) return null;
        return ['source'=>$r['source'],'page'=>$r['page'],'start'=>$a,'end'=>$b,'evidence'=>$row['evidence'],'observation'=>$row['observation']];
    } catch(DomainException|InvalidArgumentException $e) {return null;}
}
function mod_text_library__study_recent(PDO $db,array $row): array {
    $out=[];
    foreach(cms_query($db,'SELECT * FROM mod_text_library__findings WHERE study_id=? ORDER BY id DESC LIMIT 8',[$row['id']]) as $f)
        if($model=mod_text_library__finding_model($db,$row,$f)) $out[]=$model;
    return array_reverse($out);
}
function mod_text_library__study_messages(PDO $db,array $row): array {
    $last=mod_text_library__study_context($db,$row);
    return ['question'=>$row['question'],'last'=>$last,'recent_findings'=>mod_text_library__study_recent($db,$row)];
}
function mod_text_library__study_start(PDO $db,array $block,object $user,array $post): int {
    mod_text_library__transaction($db);
    $actor=$user->id;$bid=(int)$block['id'];$origin=cms_current_origin();
    if(($post['research_consent']??null)!=='1'||!cms_block_actor_current($db,$block,$user)||!cms_content_page_scope_allowed($db,$block['page_uid'],$actor,cms_site_section_host_key())) throw new DomainException('Research consent required.');
    $stamp=cms_ai_permission_stamp('text-library','library-research');
    if(!is_string($post['offer']??null)||!hash_equals(mod_text_library__study_offer($block,$origin,$stamp),$post['offer'])) throw new DomainException('Research provider changed.');
    $locale=cms_language($post['ui_language']??null);$prompt=sps_ai_prompt('library-research',$locale);
    $collection=mod_text_library__collection($post['collection']??'');$fixed=mod_text_library__collection($block['config']['collection']??'');
    if($fixed!==''&&$collection!==$fixed) throw new DomainException('Research collection unavailable.');
    $work=mod_text_library__integer($post['scope_work']??null);$question=cms_plain_text($post['question']??null,8192);
    if($work) {
        $w=mod_text_library__row($db,'work',$work);
        if(!$w||($collection!==''&&$collection!==$w['collection'])||!mod_text_library__work_model($db,$w)) throw new DomainException('Research work unavailable.');
    }
    $key=$post['request_key']??null;if(!cms_ai_hex($key,32)) throw new InvalidArgumentException('Invalid study request identity.');
    $now=time();cms_query($db,'INSERT INTO mod_text_library__studies(account_id,block_id,block_revision,collection,work_id,origin,locale,question,start_key,provider_stamp,prompt_revision,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT(account_id,start_key) DO NOTHING',
        [$actor,$bid,(int)$block['revision'],$collection,$work,$origin,$locale,$question,$key,$stamp,$prompt['revision'],$now,$now]);
    $row=cms_query($db,'SELECT * FROM mod_text_library__studies WHERE account_id=? AND start_key=?',[$actor,$key])->fetch();
    if(!$row||(int)$row['block_id']!==$bid||(int)$row['block_revision']!==(int)$block['revision']||$row['collection']!==$collection||(int)$row['work_id']!==$work||$row['origin']!==$origin||$row['locale']!==$locale||$row['question']!==$question||!hash_equals($row['provider_stamp'],$stamp)||!hash_equals($row['prompt_revision'],$prompt['revision'])) throw new DomainException('Study identity changed.');
    return (int)$row['id'];
}
function mod_text_library__study_finish_action(PDO $db,array $block,object $user,string $action,array $post): int {
    mod_text_library__transaction($db);
    if(!cms_block_actor_current($db,$block,$user)||!cms_content_page_scope_allowed($db,$block['page_uid'],$user->id,cms_site_section_host_key())) throw new DomainException('Placement changed.');
    $row=mod_text_library__study_row($db,$user->id,mod_text_library__integer($post['study']??null,1));
    if(!$row||(int)$row['block_id']!==(int)$block['id']||$row['origin']!==cms_current_origin()||(int)$row['revision']!==mod_text_library__integer($post['study_revision']??null,1)||($post['confirm']??null)!=='1') throw new DomainException('Study changed.');
    $phase=mod_text_library__study_phase($db,$row);
    if($action==='library_research_abandon'&&!in_array($phase,['started','claimed'],true)) throw new DomainException('No pending research step.');
    if(in_array($phase,['started','claimed'],true)) cms_external_receipt_inside($db,'text-library.research',mod_text_library__study_receipt_scope($row),$row['attempt_key'],$user->id,'abandoned',time());
    if($action==='library_research_delete') {
        cms_query($db,'DELETE FROM mod_text_library__studies WHERE id=? AND account_id=?',[$row['id'],$user->id]);return 0;
    }
    cms_query($db,'UPDATE mod_text_library__studies SET revision=revision+1,updated_at=max(updated_at,?) WHERE id=? AND account_id=?',[time(),$row['id'],$user->id]);
    return (int)$row['id'];
}
function mod_text_library__study_step(PDO $db,array $block,object $user,array $post): array {
    $actor=$user->id;$id=mod_text_library__integer($post['study']??null,1);$rev=mod_text_library__integer($post['study_revision']??null,1);
    $key=$post['request_key']??null;if(!cms_ai_hex($key,32)) throw new InvalidArgumentException('Invalid step identity.');
    if(!cms_rate_reserve('library-ai-user',(string)$actor,3,60)||!cms_rate_reserve('library-ai-block',(string)$block['id'],200,86400)) return ['result'=>'limit','id'=>$id];
    $job=cms_transaction($db,static function(PDO $db)use($actor,$block,$id,$rev,$key): array {
        $row=mod_text_library__research_scope($db,$actor,$id);
        if((int)$row['block_id']!==(int)$block['id']) throw new DomainException('Study placement changed.');
        $phase=mod_text_library__study_phase($db,$row);
        // Earlier keys remain reserved by the common journal, even if the
        // latest checkpoint now refers to a different attempt.
        $prior=$row['attempt_key']===$key?$phase:cms_external_attempt_phase($db,'text-library.research',mod_text_library__study_receipt_scope($row),$key);
        if(!mod_text_library__research_reservation($row['attempt_key'],$phase,$key,$prior,(int)$row['revision'],$rev,(int)$row['finished']===1))
            return ['new'=>false,'phase'=>$phase];
        // Recompute previous read and recent approved findings before reserving.
        $context=mod_text_library__study_messages($db,$row);
        if(cms_query($db,'UPDATE mod_text_library__studies SET revision=revision+1,attempt_key=?,updated_at=max(updated_at,?) WHERE id=? AND account_id=? AND revision=?',[$key,time(),$id,$actor,$rev])->rowCount()!==1) throw new DomainException('Study changed.');
        $row['revision']=$rev+1;$row['attempt_key']=$key;
        cms_external_receipt_inside($db,'text-library.research',mod_text_library__study_receipt_scope($row),$key,$actor,'started',time());
        return ['new'=>true,'row'=>$row,'context'=>$context,'context_hash'=>mod_text_library__ai_hash($context)];
    });
    if(!$job['new']) return ['result'=>match($job['phase']){'completed'=>'saved','started','claimed'=>'pending',default=>'error'},'id'=>$id];
    $row=$job['row'];$stamp=$row['provider_stamp'];$scope=mod_text_library__study_receipt_scope($row);$adapter='text-library.research';
    try {
    $prompt=sps_ai_prompt('library-research',$row['locale']);$decl=cms_module_package('text-library')['capabilities']['ai']['tasks']['library-research'];
    $delegated=array_keys($decl['operations']);$full=cms_ai_core_tools('text-library','library-research',$stamp,$delegated);
    $contracts=mod_text_library__research_contracts($full);
    $guard=static function()use($db,$actor,$id,$row,$job,$key): void {
        $check=static function(PDO $db)use($actor,$id,$row,$job,$key): void {
            $s=mod_text_library__research_scope($db,$actor,$id);
            if((int)$s['revision']!==(int)$row['revision']||$s['attempt_key']!==$key||(int)$s['finished']!==0||
                mod_text_library__study_phase($db,$s)!=='claimed'||!hash_equals($job['context_hash'],mod_text_library__ai_hash(mod_text_library__study_messages($db,$s)))) throw new DomainException('Research context changed.');
        };
        if($db->inTransaction()) $check($db);else cms_transaction($db,$check);
    };
        cms_external_run_reserved($db,$adapter,$scope,$key,$actor,$guard,
            static fn()=>[['role'=>'system','content'=>$prompt['text']."\n\nSERVER READ CONTRACTS: ".json_encode($contracts,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)],['role'=>'user','content'=>json_encode($job['context'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]],
            static function(array $messages)use($stamp,$guard,$contracts,$id,$job,$row,$actor,$delegated): array {
                $raw=cms_ai_model('text-library','library-research',$messages,$stamp,$guard);
                $p=mod_text_library__research_plan(sps_ai_result_object($raw,['next','findings']),$contracts,$id,$job['context']['last']);
                $p['result']=null;
                if($p['next']!==null) {
                    if($row['last_read_json']!==null&&json_decode($row['last_read_json'],true,16,JSON_THROW_ON_ERROR)===$p['next']&&!$p['findings']) throw new DomainException('Research made no progress.');
                    $read=cms_ai_core_read('text-library','library-research',$stamp,$row['origin'],['read'=>$p['next']],$guard,$actor,$delegated);
                    $p['result']=$read['results']['read'];
                }
                return $p;
            },
            static function(array $p)use($db,$actor,$id,$row,$adapter,$scope,$key): void {
                $current=mod_text_library__research_scope($db,$actor,$id);
                $next=$p['next'];$digest=null;$json=null;
                if($next!==null) {
                    $fresh=mod_text_library__research_dispatch($db,$current,$next['operation'],$next['input']);
                    $digest=mod_text_library__ai_hash($fresh);
                    if(!hash_equals($digest,mod_text_library__ai_hash($p['result']))) throw new DomainException('New source changed before commit.');
                    $json=json_encode($next,JSON_THROW_ON_ERROR);
                }
                foreach($p['findings'] as $f) cms_query($db,'INSERT INTO mod_text_library__findings(study_id,section_id,source_token,text_page,quote_start,quote_end,evidence,observation,created_at) VALUES(?,?,?,?,?,?,?,?,?) ON CONFLICT(study_id,section_id,source_token,quote_start,quote_end) DO NOTHING',
                    [$id,$f['section_id'],$f['source_token'],$f['text_page'],$f['quote_start'],$f['quote_end'],$f['evidence'],$f['observation'],time()]);
                if(cms_query($db,'UPDATE mod_text_library__studies SET last_read_json=?,last_read_sha256=?,finished=?,revision=revision+1,updated_at=max(updated_at,?) WHERE id=? AND account_id=? AND revision=? AND attempt_key=?',
                    [$json,$digest,$next===null?1:0,time(),$id,$actor,$row['revision'],$key])->rowCount()!==1) throw new DomainException('Research checkpoint changed.');
                cms_external_receipt_inside($db,$adapter,$scope,$key,$actor,'completed',time());
            },
            static function()use($db,$adapter,$scope,$key,$actor): void {
                cms_transaction($db,static function(PDO $db)use($adapter,$scope,$key,$actor): void {
                    if(in_array(cms_external_attempt_phase($db,$adapter,$scope,$key),['started','claimed'],true)) cms_external_receipt_inside($db,$adapter,$scope,$key,$actor,'failed',time());
                });
            });
        return ['result'=>'saved','id'=>$id];
    } catch(Throwable $e) {
        try {
            cms_transaction($db,static function(PDO $db)use($adapter,$scope,$key,$actor): void {
                if(in_array(cms_external_attempt_phase($db,$adapter,$scope,$key),['started','claimed'],true)) cms_external_receipt_inside($db,$adapter,$scope,$key,$actor,'failed',time());
            });
        } catch(Throwable $ignored) {}
        error_log('CMS: research step failed: '.get_class($e));return ['result'=>'error','id'=>$id];
    }
}
function mod_text_library__research_action(array $block,object $user,string $action,array $post): array {
    require_once DR.'/system/content-backup.php';
    $db=cms_module_db('text-library');$lock=sps_backup_lock(false);
    try {
        if($action==='library_research_step') $r=mod_text_library__study_step($db,$block,$user,$post);
        elseif($action==='library_research_start') $r=['result'=>'saved','id'=>cms_transaction($db,static fn(PDO $db)=>mod_text_library__study_start($db,$block,$user,$post))];
        elseif(in_array($action,['library_research_abandon','library_research_delete'],true)) $r=['result'=>'saved','id'=>cms_transaction($db,static fn(PDO $db)=>mod_text_library__study_finish_action($db,$block,$user,$action,$post))];
        else throw new DomainException('Unknown research action.');
        return ['result'=>$r['result'],'params'=>$r['id']?['tlstudy_'.(int)$block['id']=>$r['id']]:[]];
    } finally {fclose($lock);}
}
function mod_text_library__research_model(PDO $db,array $block,array $form,int $actor): array {
    $id=(int)$block['id'];$origin=cms_current_origin();$ready=false;$offer='';
    try {$stamp=cms_ai_permission_stamp('text-library','library-research');$offer=mod_text_library__study_offer($block,$origin,$stamp);$ready=true;}catch(Throwable $e){}
    $page=mod_text_library__integer($_GET['tlsp_'.$id]??1,1);
    $where=' FROM mod_text_library__studies WHERE account_id=? AND block_id=? AND origin=?';
    $list=cms_query_page($db,'SELECT count(*)'.$where,'SELECT id,question,collection,work_id,finished,updated_at'.$where.' ORDER BY updated_at DESC,id DESC LIMIT ? OFFSET ?',[$actor,$id,$origin],$page,10);
    $out=['form'=>$form,'ready'=>$ready,'offer'=>$offer,'request_key'=>bin2hex(random_bytes(16)),'studies'=>$list,'selected'=>null];
    $selected=mod_text_library__integer($_GET['tlstudy_'.$id]??0);
    if(!$selected) return $out;
    $row=mod_text_library__study_row($db,$actor,$selected);
    if(!$row||(int)$row['block_id']!==$id||$row['origin']!==$origin) return $out;
    $phase=mod_text_library__study_phase($db,$row);$canStep=false;$contextOk=false;
    try {
        mod_text_library__study_placement($db,$row,$actor);$contextOk=true;
        mod_text_library__research_scope($db,$actor,$selected);mod_text_library__study_context($db,$row);
        $canStep=(int)$row['finished']===0&&!in_array($phase,['started','claimed'],true);
    } catch(Throwable $e){}
    $findings=['items'=>[],'pages'=>1,'number'=>1,'total'=>0];
    if($contextOk) {
        $records=(static function()use($db,$row): iterable {
            foreach(cms_query($db,'SELECT * FROM mod_text_library__findings WHERE study_id=? ORDER BY id',[$row['id']]) as $f)
                if($m=mod_text_library__finding_model($db,$row,$f)) yield $m;
        })();
        $findings=mod_text_library__page($records,mod_text_library__integer($_GET['tlfp_'.$id]??1,1),12);
    }
    $out['selected']=['id'=>$selected,'question'=>$row['question'],'collection'=>$row['collection'],'work'=>(int)$row['work_id'],'revision'=>(int)$row['revision'],
        'finished'=>(int)$row['finished']===1,'phase'=>$phase,'can_step'=>$canStep,'context_ok'=>$contextOk,'findings'=>$findings];
    return $out;
}
