<?php
require_once __DIR__.'/model.php';
return [
    'options'=>static fn()=>[],
    'fields'=>static fn(array $o)=>[
        ['key'=>'context_turns','label'=>cms_mt('ai-chat','context_turns'),'type'=>'number','min'=>0,'max'=>100,'default'=>12,'required'=>true],
        ['key'=>'per_minute','label'=>cms_mt('ai-chat','per_minute'),'type'=>'number','min'=>1,'max'=>60,'default'=>3,'required'=>true],
        ['key'=>'daily_limit','label'=>cms_mt('ai-chat','daily_limit'),'type'=>'number','min'=>1,'max'=>1000000,'default'=>200,'required'=>true],
        ['key'=>'size','label'=>cms_t('records_per_page'),'type'=>'number','min'=>1,'max'=>200,'default'=>20,'required'=>true]
    ],
    'validate'=>static function($c): array {
        if (!is_array($c)) throw new InvalidArgumentException('Invalid settings.');
        return ['title'=>cms_plain_text($c['title']??'',4096,true),
            'context_turns'=>cms_block_bounded_int($c['context_turns']??null,0,100,12),
            'per_minute'=>cms_block_bounded_int($c['per_minute']??null,1,60,3),
            'daily_limit'=>cms_block_bounded_int($c['daily_limit']??null,1,1000000,200),
            'size'=>cms_block_bounded_int($c['size']??null,1,200,20)];
    },
    'action'=>'cms_chat_action',
    'model'=>static function(array $block,object $page): array {
        $c=$block['config'];$id=(int)$block['id'];$form=cms_block_form($block);
        $history=['items'=>[],'pages'=>1,'number'=>1];$ready=false;
        if ($form['allowed']) {
            $history=cms_chat_history(cms_chat_db(),$id,(int)$GLOBALS['User']->id,cms_block_number($id),cms_block_bounded_int($c['size']??null,1,200,20));
            try {$ready=!empty(sps_ai_active_connection()['ready']);}catch(Throwable $e){}
        }
        return ['title'=>$c['title']!==''?$c['title']:cms_mt('ai-chat','title'),'items'=>$history['items'],'form'=>$form,'ready'=>$ready,
            'languages'=>cms_languages(),'locale'=>cms_locale(),'request_key'=>$form['allowed']?bin2hex(random_bytes(16)):'',
            'login'=>cms_local_path('/account.php',cms_locale())]
            +cms_block_pagination(sps_site_page_path($page->id),$id,$history['number'],$history['pages']);
    }
];
