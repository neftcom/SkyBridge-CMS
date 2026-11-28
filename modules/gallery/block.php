<?php
require_once __DIR__.'/model.php';
return [
    'search'=>'cms_gallery_search',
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
        $album['title']=cms_gallery_album_title($album,cms_content_locale());
        $id=(int)$block['id'];$path=sps_site_page_path($page->id);
        $selected=array_key_exists('pi_'.$id,$_GET)?(filter_var($_GET['pi_'.$id],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0):null;
        $data=cms_gallery_items($db,(int)$c['album'],cms_block_number($id),cms_block_bounded_int($c['size']??null,1,200,20),true,$selected);
        $items=[];
        foreach($data['items'] as $r) if ($r['url']!=='') {
            $r['title']=$r['caption']!==''?$r['caption']:$album['title'];$r['summary']=$album['title'];
            $r['href']=cms_block_url($path,$id,1,['pi_'.$id=>(string)$r['id']]).'#block-'.$id;
            $items[]=$r;
        }
        return ['title'=>$c['title']!==''?$c['title']:$album['title'],'items'=>$items,'detail'=>$selected!==null,
            'back'=>cms_block_url($path,$id,1,['pi_'.$id=>null]).'#block-'.$id]
            +cms_block_pagination($path,$id,$data['number'],$data['pages']);
    }
];
