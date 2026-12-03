<?php
require_once dirname(__DIR__).'/sitemap.php';
return [
    'options'=>static fn()=>[],
    'fields'=>static fn(array $o)=>[['key'=>'size','label'=>cms_t('j0478'),'type'=>'number','min'=>1,'max'=>200,'default'=>50,'required'=>true]],
    'validate'=>static function($c): array {
        if (!is_array($c)) throw new InvalidArgumentException('Invalid sitemap block.');
        return ['title'=>cms_plain_text($c['title']??'',4096,true),'size'=>cms_block_bounded_int($c['size']??null,1,200,50)];
    },
    'requests'=>static fn(array $block,object $page): array=>['slice'=>['operation'=>'sitemap.page','input'=>[
        'number'=>cms_block_number((int)$block['id']),'size'=>cms_block_bounded_int($block['config']['size']??null,1,200,50)]]],
    'model'=>static function(array $block,object $page,array $data): array {
        $id=(int)$block['id'];$c=$block['config'];$slice=$data['slice'];
        return ['title'=>$c['title']!==''?$c['title']:cms_t('j0334'),'items'=>$slice['items']]
            +cms_block_pagination(sps_site_page_path($page->id),$id,$slice['number'],$slice['pages']);
    }
];
