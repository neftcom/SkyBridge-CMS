<?php
require_once __DIR__.'/actions.php';
require_once __DIR__.'/guest.php';
require_once dirname(__DIR__,2).'/system/core/login-policy.php';
return [
    'options'=>static function(): array {
        $duty=['0'=>cms_mt('ai-chat','m0045')];
        if (cms_db_exists()) {
            $db=cms_db();
            foreach($db->query('SELECT id,login FROM core_accounts ORDER BY login') as $a)
                if (cms_chat_duty_eligible($db,(int)$a['id'])) $duty[(string)$a['id']]=$a['login'];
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
    'model'=>static function(array $block,object $page): array {
        $c=$block['config'];$id=(int)$block['id'];$form=cms_block_form($block,cms_content_access_actor($GLOBALS['User']??null));
        if (!($GLOBALS['User']->authorized??false)) return cms_chat_guest_model($block,$page);
        $history=['items'=>[],'pages'=>1,'number'=>1];$inbox=[];$selected=null;$people=[];$ready=false;$send=false;
        $mode=$c['mode']??'all';$path=sps_site_page_path($page->id);
        $kinds=array_values(array_filter(['ai','direct','group','mixed'],static fn($k)=>cms_chat_mode_allowed($mode,$k)));
        if ($form['allowed']) {
            $db=cms_chat_db();$actor=(int)$GLOBALS['User']->id;
            $state=cms_transaction($db,static function(PDO $db) use($actor,$mode,$id,$c,$path) {
                $inbox=cms_chat_inbox($db,$actor,$mode);
                $inbox=array_merge(cms_chat_duty_inbox($db,$actor,$mode),$inbox);
                usort($inbox,static fn($a,$b)=>($b['activity']??0)<=>($a['activity']??0)?:($b['latest']??0)<=>($a['latest']??0));
                $requested=$_GET['ch_'.$id]??($inbox[0]['chat_id']??'');$selected=null;$people=[];$send=false;$ready=false;
                $history=['items'=>[],'pages'=>1,'number'=>1];
                foreach($inbox as &$row) {
                    $row['href']=cms_block_url($path,$id,1,['ch_'.$id=>$row['chat_id']]).'#block-'.$id;
                    if ($row['chat_id']===$requested) $selected=$row['kind']==='support'?cms_chat_duty_thread($db,$requested,$actor):cms_chat_member($db,$row['chat_id'],$actor,false);
                }
                unset($row);
                if ($selected&&$selected['state']==='active') {
                    $chat=$selected['chat_id'];
                    if ($selected['kind']==='direct') foreach($inbox as $row) if ($row['chat_id']===$chat&&$selected['title']==='') $selected['title']=$row['peer']??'';
                    $size=cms_block_bounded_int($c['size']??null,1,200,20);
                    $number=cms_block_number($id);
                    if ($selected['kind']==='support') {
                        $history=cms_chat_guest_history($db,$chat,$number,$size);$send=true;
                    } else {
                        $target=filter_var($_GET['cm_'.$id]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                        if ($target!==false) $number=cms_chat_history_target($db,$chat,$actor,$target,$size)??$number;
                        $history=cms_chat_history($db,$chat,$actor,$number,$size);
                        $people=cms_chat_people($db,$chat,$actor);$send=cms_chat_can_send($db,$selected,$actor);
                        if (in_array($selected['kind'],['ai','mixed'],true))
                            $ready=cms_ai_allowed('ai-chat',$selected['kind']==='ai'?'private-chat':'mixed-chat');
                    }
                }
                return compact('inbox','selected','history','people','send','ready');
            });
            extract($state,EXTR_OVERWRITE);
        }
        return ['title'=>$c['title']!==''?$c['title']:cms_mt('ai-chat','j0391'),'items'=>$history['items'],'form'=>$form,
            'audience'=>'registered','actor'=>(int)($GLOBALS['User']->id??0),'inbox'=>$inbox,'selected'=>$selected,'people'=>$people,'send'=>$send,'ready'=>$ready,'kinds'=>$kinds,
            'languages'=>cms_languages(),'locale'=>cms_locale(),'request_key'=>$form['allowed']?bin2hex(random_bytes(16)):'',
            'login'=>cms_login_public_accounts()?cms_local_path('/account.php',cms_locale()):null,'refresh'=>cms_block_url($path,$id,1,$selected?['ch_'.$id=>$selected['chat_id']]:[]). '#block-'.$id]
            +cms_block_pagination($path,$id,$history['number'],$history['pages'],$selected?['ch_'.$id=>$selected['chat_id']]:[]);
    }
];
