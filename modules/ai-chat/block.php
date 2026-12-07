<?php
require_once __DIR__.'/actions.php';
require_once __DIR__.'/guest.php';
require_once dirname(__DIR__,2).'/system/core/login-policy.php';
// A single module batch shares only data authorized for this session.
// Per-placement forms, links, nonce and guest bindings remain independent.
function cms_chat_read_models(PDO $db,array $blocks,object $page,?int $actor): array {
    if (!$db->inTransaction()) throw new LogicException('Chat render snapshot required.');
    $out=[];$shared=[];
    foreach($blocks as $block) {
        try {$out[]=['model'=>cms_chat_read_model($db,$block,$page,$actor,$shared),'failed'=>0];}
        catch(Throwable $e) {
            error_log('CMS: chat render unavailable: '.get_class($e));
            $out[]=['model'=>null,'failed'=>1];
        }
    }
    return $out;
}
function cms_chat_read_model(PDO $db,array $block,object $page,?int $actor,array &$shared): array {
    $c=$block['config'];$id=(int)$block['id'];$form=cms_block_form($block,$actor);
    if ($actor===null) return cms_chat_guest_model($db,$block,$page);
    $history=['items'=>[],'pages'=>1,'number'=>1];$inbox=[];$selected=null;$people=[];$ready=false;$send=false;
    $mode=$c['mode']??'all';$path=sps_site_page_path($page->id);
    $kinds=array_values(array_filter(['ai','direct','group','mixed'],static fn($k)=>cms_chat_mode_allowed($mode,$k)));
    if ($form['allowed']) {
        $all=$shared['inbox']??=array_merge(cms_chat_duty_inbox($db,$actor,'all'),cms_chat_inbox($db,$actor,'all'));
        $inbox=array_values(array_filter($all,static fn($r)=>$r['kind']==='support'?in_array($mode,['all','users'],true):cms_chat_mode_allowed($mode,$r['kind'])));
        usort($inbox,static fn($a,$b)=>($b['activity']??0)<=>($a['activity']??0)?:($b['latest']??0)<=>($a['latest']??0));
        $requested=$_GET['ch_'.$id]??($inbox[0]['chat_id']??'');
        foreach($inbox as &$row) {
            $row['href']=cms_block_url($path,$id,1,['ch_'.$id=>$row['chat_id']]).'#block-'.$id;
            if ($row['chat_id']!==$requested) continue;
            $key=serialize([$row['kind'],$requested]);
            if (!array_key_exists($key,$shared['member']??[]))
                $shared['member'][$key]=$row['kind']==='support'?cms_chat_duty_thread($db,$requested,$actor):cms_chat_member($db,$requested,$actor,false);
            $selected=$shared['member'][$key];
        }
        unset($row);
        if ($selected&&$selected['state']==='active') {
            $chat=$selected['chat_id'];$kind=$selected['kind'];
            if ($kind==='direct') foreach($inbox as $row) if ($row['chat_id']===$chat&&$selected['title']==='') $selected['title']=$row['peer']??'';
            $size=cms_block_bounded_int($c['size']??null,1,200,20);$number=cms_block_number($id);
            if ($kind!=='support') {
                $target=filter_var($_GET['cm_'.$id]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if ($target!==false) {
                    $targetKey=serialize([$chat,$target,$size]);
                    if (!array_key_exists($targetKey,$shared['target']??[])) $shared['target'][$targetKey]=cms_chat_history_target($db,$chat,$actor,$target,$size);
                    $number=$shared['target'][$targetKey]??$number;
                }
            }
            $historyKey=serialize([$kind,$chat,$number,$size]);
            $history=$shared['history'][$historyKey]??=($kind==='support'?cms_chat_guest_history($db,$chat,$number,$size):cms_chat_history($db,$chat,$actor,$number,$size));
            if ($kind==='support') $send=true;
            else {
                $people=$shared['people'][$chat]??=cms_chat_people($db,$chat,$actor);
                $send=$shared['send'][$chat]??=cms_chat_can_send($db,$selected,$actor);
                if (in_array($kind,['ai','mixed'],true))
                    $ready=$shared['ready'][$kind]??=cms_ai_allowed('ai-chat',$kind==='ai'?'private-chat':'mixed-chat');
            }
        }
    }
    $scheduler=[];$spatial=[];
    if(($selected['kind']??null)==='ai'&&$send&&$ready) {
        require_once dirname(__DIR__,2).'/system/core/api.php';
        require_once dirname(__DIR__,2).'/system/core/module-evidence.php';
        require_once dirname(__DIR__,2).'/system/core/scheduler-analysis.php';
        try {$scheduler=$shared['scheduler_evidence']??=cms_scheduler_analysis_candidates($db,$actor);}
        catch(DomainException|InvalidArgumentException $e) {}
        require_once dirname(__DIR__,2).'/system/core/spatial-evidence.php';
        try {$spatial=$shared['spatial_evidence']??=cms_spatial_preview_candidates($db,$actor);}
        catch(DomainException|InvalidArgumentException $e) {}
    }
    return ['scheduler_evidence'=>$scheduler,'spatial_evidence'=>$spatial,'title'=>$c['title']!==''?$c['title']:cms_mt('ai-chat','j0391'),'items'=>$history['items'],'form'=>$form,
        'audience'=>'registered','actor'=>$actor,'origin'=>cms_current_origin(),'inbox'=>$inbox,'selected'=>$selected,'people'=>$people,'send'=>$send,'ready'=>$ready,'kinds'=>$kinds,
        'languages'=>cms_languages(),'locale'=>cms_locale(),'request_key'=>$form['allowed']?bin2hex(random_bytes(16)):'',
        'login'=>cms_login_public_accounts()?cms_local_path('/account.php',cms_locale()):null,'refresh'=>cms_block_url($path,$id,1,$selected?['ch_'.$id=>$selected['chat_id']]:[]). '#block-'.$id]
        +cms_block_pagination($path,$id,$history['number'],$history['pages'],$selected?['ch_'.$id=>$selected['chat_id']]:[]);
}
return [
    'options'=>static function(): array {
        $duty=['0'=>cms_mt('ai-chat','m0045')];
        if (cms_db_exists()) {
            $db=cms_db();
            foreach(cms_chat_duty_options($db) as $a) $duty[(string)$a['id']]=$a['login'];
        }
        return ['duty'=>$duty];
    },
    'fields'=>static fn(array $o)=>[
        ['key'=>'guest_mode','label'=>cms_mt('ai-chat','m0044'),'type'=>'select','options'=>['off'=>cms_mt('ai-chat','m0045'),'ai'=>cms_mt('ai-chat','m0014'),'duty'=>cms_mt('ai-chat','m0046')],'default'=>'off'],
        ['key'=>'guest_duty','label'=>cms_mt('ai-chat','m0046'),'type'=>'select','options'=>$o['duty'],'default'=>'0'],
        ['key'=>'mode','label'=>cms_mt('ai-chat','m0011'),'type'=>'select','options'=>['all'=>cms_mt('ai-chat','m0012'),'users'=>cms_mt('ai-chat','m0013'),'ai'=>cms_mt('ai-chat','m0014')],'default'=>'all','required'=>true],
        ['key'=>'context_turns','label'=>cms_mt('ai-chat','m0002'),'type'=>'number','min'=>0,'max'=>100,'default'=>12,'required'=>true],
        ['key'=>'per_minute','label'=>cms_mt('ai-chat','m0003'),'type'=>'number','min'=>1,'max'=>60,'default'=>3,'required'=>true],
        ['key'=>'daily_limit','label'=>cms_mt('ai-chat','m0004'),'type'=>'number','min'=>1,'max'=>1000000,'default'=>200,'required'=>true],
        ['key'=>'size','label'=>cms_t('j0478'),'type'=>'number','min'=>1,'max'=>200,'default'=>20,'required'=>true]
    ],
    'validate'=>static function($c): array {
        if (!is_array($c)||!in_array($c['mode']??'all',['all','users','ai'],true)) throw new InvalidArgumentException('Invalid settings.');
        return ['title'=>cms_plain_text($c['title']??'',4096,true),'mode'=>$c['mode']??'all',
            'context_turns'=>cms_block_bounded_int($c['context_turns']??null,0,100,12),
            'per_minute'=>cms_block_bounded_int($c['per_minute']??null,1,60,3),
            'daily_limit'=>cms_block_bounded_int($c['daily_limit']??null,1,1000000,200),
            'size'=>cms_block_bounded_int($c['size']??null,1,200,20)]+cms_chat_guest_config($c);
    },
    'action'=>'cms_chat_action',
    'read_models'=>'cms_chat_read_models',
    'model'=>static function(array $block,object $page,array $data): ?array {
        if ($data['placement']['failed']) throw new RuntimeException('Chat render unavailable.');
        return $data['placement']['model'];
    }
];
