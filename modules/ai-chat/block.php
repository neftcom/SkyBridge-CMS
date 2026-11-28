<?php
require_once __DIR__.'/actions.php';
require_once dirname(__DIR__,2).'/system/core/login-policy.php';
return [
    'options'=>static fn()=>[],
    'fields'=>static fn(array $o)=>[
        ['key'=>'mode','label'=>cms_mt('ai-chat','mode'),'type'=>'select','options'=>['all'=>cms_mt('ai-chat','all'),'users'=>cms_mt('ai-chat','users'),'ai'=>cms_mt('ai-chat','ai')],'default'=>'all','required'=>true],
        ['key'=>'context_turns','label'=>cms_mt('ai-chat','context_turns'),'type'=>'number','min'=>0,'max'=>100,'default'=>12,'required'=>true],
        ['key'=>'per_minute','label'=>cms_mt('ai-chat','per_minute'),'type'=>'number','min'=>1,'max'=>60,'default'=>3,'required'=>true],
        ['key'=>'daily_limit','label'=>cms_mt('ai-chat','daily_limit'),'type'=>'number','min'=>1,'max'=>1000000,'default'=>200,'required'=>true],
        ['key'=>'size','label'=>cms_t('records_per_page'),'type'=>'number','min'=>1,'max'=>200,'default'=>20,'required'=>true]
    ],
    'validate'=>static function($c): array {
        if (!is_array($c)||!in_array($c['mode']??'all',['all','users','ai'],true)) throw new InvalidArgumentException('Invalid settings.');
        return ['title'=>cms_plain_text($c['title']??'',4096,true),'mode'=>$c['mode']??'all',
            'context_turns'=>cms_block_bounded_int($c['context_turns']??null,0,100,12),
            'per_minute'=>cms_block_bounded_int($c['per_minute']??null,1,60,3),
            'daily_limit'=>cms_block_bounded_int($c['daily_limit']??null,1,1000000,200),
            'size'=>cms_block_bounded_int($c['size']??null,1,200,20)];
    },
    'action'=>'cms_chat_action',
    'model'=>static function(array $block,object $page): array {
        $c=$block['config'];$id=(int)$block['id'];$form=cms_block_form($block);
        $history=['items'=>[],'pages'=>1,'number'=>1];$inbox=[];$selected=null;$people=[];$ready=false;$send=false;
        $mode=$c['mode']??'all';$path=sps_site_page_path($page->id);
        $kinds=array_values(array_filter(['ai','direct','group','mixed'],static fn($k)=>cms_chat_mode_allowed($mode,$k)));
        if ($form['allowed']) {
            $db=cms_chat_db();$actor=(int)$GLOBALS['User']->id;
            $state=cms_transaction($db,static function(PDO $db) use($actor,$mode,$id,$c,$path) {
                $inbox=cms_chat_inbox($db,$actor,$mode);
                $requested=$_GET['ch_'.$id]??($inbox[0]['chat_id']??'');$selected=null;$people=[];$send=false;$ready=false;
                $history=['items'=>[],'pages'=>1,'number'=>1];
                foreach($inbox as &$row) {
                    $row['href']=cms_block_url($path,$id,1,['ch_'.$id=>$row['chat_id']]).'#block-'.$id;
                    if ($row['chat_id']===$requested) $selected=cms_chat_member($db,$row['chat_id'],$actor,false);
                }
                unset($row);
                if ($selected&&$selected['state']==='active') {
                    $chat=$selected['chat_id'];
                    $size=cms_block_bounded_int($c['size']??null,1,200,20);
                    $number=cms_block_number($id);
                    $target=filter_var($_GET['cm_'.$id]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                    if ($target!==false) $number=cms_chat_history_target($db,$chat,$actor,$target,$size)??$number;
                    $history=cms_chat_history($db,$chat,$actor,$number,$size);
                    $people=cms_chat_people($db,$chat,$actor);$send=cms_chat_can_send($db,$selected,$actor);
                    if (in_array($selected['kind'],['ai','mixed'],true))
                        $ready=cms_ai_allowed('ai-chat',$selected['kind']==='ai'?'private-chat':'mixed-chat');
                }
                return compact('inbox','selected','history','people','send','ready');
            });
            extract($state,EXTR_OVERWRITE);
        }
        return ['title'=>$c['title']!==''?$c['title']:cms_mt('ai-chat','title'),'items'=>$history['items'],'form'=>$form,
            'inbox'=>$inbox,'selected'=>$selected,'people'=>$people,'send'=>$send,'ready'=>$ready,'kinds'=>$kinds,
            'languages'=>cms_languages(),'locale'=>cms_locale(),'request_key'=>$form['allowed']?bin2hex(random_bytes(16)):'',
            'login'=>cms_login_public_accounts()?cms_local_path('/account.php',cms_locale()):null,'refresh'=>cms_block_url($path,$id,1,$selected?['ch_'.$id=>$selected['chat_id']]:[]). '#block-'.$id]
            +cms_block_pagination($path,$id,$history['number'],$history['pages'],$selected?['ch_'.$id=>$selected['chat_id']]:[]);
    }
];
