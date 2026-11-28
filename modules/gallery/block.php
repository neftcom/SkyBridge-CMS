<?php
require_once __DIR__.'/model.php';
return [
    'scope'=>static fn(array $c): string=>(string)$c['album'],
    'options'=>static fn()=>['albums'=>array_column(cms_gallery_albums(),'title','id')],
    'fields'=>static fn(array $o)=>[
        ['key'=>'album','label'=>cms_mt('gallery','album'),'type'=>'select','options'=>$o['albums'],'required'=>true],
        ['key'=>'size','label'=>cms_t('records_per_page'),'type'=>'number','min'=>1,'max'=>200,'default'=>20,'required'=>true]
    ],
    'validate'=>static function($c): array {
        if (!is_array($c)) throw new InvalidArgumentException('Invalid settings.');
        $album=cms_block_int($c['album']??null,1);cms_gallery_album(cms_gallery_db(),$album);
        return ['album'=>$album,'title'=>cms_plain_text($c['title']??'',4096,true),'size'=>cms_block_bounded_int($c['size']??null,1,200,20)];
    },
    'model'=>static function(array $block,object $page): array {
        $c=$block['config'];$db=cms_gallery_db();$album=cms_gallery_album($db,(int)$c['album']);
        $data=cms_gallery_items($db,(int)$c['album'],cms_block_number((int)$block['id']),cms_block_bounded_int($c['size']??null,1,200,20),true);
        return ['title'=>$c['title']!==''?$c['title']:$album['title'],'items'=>array_values(array_filter($data['items'],static fn($r)=>$r['url']!==''))]
            +cms_block_pagination(sps_site_page_path($page->id),(int)$block['id'],$data['number'],$data['pages']);
    }
];
