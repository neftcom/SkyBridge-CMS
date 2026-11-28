<?php
require_once dirname(__DIR__,2).'/system/core/translations.php';
return [
    'search'=>static function(PDO $db,array $block,string $kind): iterable {
        if (!in_array($kind,['all','page'],true)) return;
        $c=$block['config'];
        yield ['kind'=>'page','title'=>$c['title']!==''?$c['title']:html_entity_decode(strip_tags($block['name']),ENT_QUOTES|ENT_HTML5,'UTF-8'),'text'=>$c['body']];
    },
    'options'=>static fn()=>[],
    'fields'=>static fn(array $o)=>[['key'=>'body','label'=>cms_t('body'),'type'=>'textarea','required'=>true]],
    'validate'=>static function($config): array {
        if (!is_array($config)) throw new InvalidArgumentException('Invalid block configuration.');
        return ['title'=>cms_plain_text($config['title']??'',4096,true),'body'=>cms_plain_text($config['body']??'',2000000)];
    },
    'model'=>static fn(array $block,object $page)=>$block['config']
];
