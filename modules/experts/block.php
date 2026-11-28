<?php
require_once __DIR__.'/model.php';
return [
    'search'=>'cms_profile_search',
    'scope'=>static fn(array $config): string=>(string)$config['collection'],
    'options'=>static function(): array {
        return ['collections'=>array_column(cms_profile_collections(),'label','id')];
    },
    'fields'=>static fn(array $o)=>[
        ['key'=>'collection','label'=>cms_mt('experts','collections'),'type'=>'select','options'=>$o['collections'],'required'=>true],
        ['key'=>'size','label'=>cms_t('records_per_page'),'type'=>'number','min'=>1,'max'=>200,'default'=>20,'required'=>true]
    ],
    'validate'=>static function($config): array {
        if (!is_array($config)) throw new InvalidArgumentException('Invalid block configuration.');
        $id=cms_profile_id($config['collection']??null);
        cms_profile_collection(cms_profiles_db(),$id);
        $size=filter_var($config['size']??20,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>200]]);
        if ($size===false) throw new InvalidArgumentException('Select 1–200 records per page.');
        return ['collection'=>$id,'size'=>$size,'title'=>cms_plain_text($config['title']??'',4096,true)];
    },
    'model'=>static function(array $block,object $page): ?array {
        $cfg=$block['config'];$id=cms_profile_id($cfg['collection']??null);
        $db=cms_profiles_db();
        $collection=cms_profile_collection($db,$id);
        $size=cms_block_int($cfg['size']??20,1);
        if ($size>200) throw new RuntimeException('Invalid block size.');
        $number=filter_var($_GET['bp_'.$block['id']]??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
        $selected=array_key_exists('pi_'.$block['id'],$_GET)?(filter_var($_GET['pi_'.$block['id']],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0):null;
        $rows=cms_profiles_page($db,$id,$number,$size,true,$selected);
        $locale=cms_content_locale();$fields=cms_profile_fields($db,$id,false,$locale);$fields=array_filter($fields,static fn($f)=>(int)$f['public']===1);
        $values=[];
        if ($rows['items']) {
            $ids=array_column($rows['items'],'id');$bind=implode(',',array_fill(0,count($ids),'?'));
            $sql='SELECT v.profile_id,v.field_id,v.value,v.text_i18n,f.field_type FROM mod_experts__values v JOIN mod_experts__fields f ON f.collection_id=v.collection_id AND f.id=v.field_id WHERE v.collection_id=? AND f.public=1 AND f.archived=0 AND v.profile_id IN ('.$bind.')';
            foreach(cms_query($db,$sql,[$id,...$ids])->fetchAll() as $v) $values[$v['profile_id']][$v['field_id']]=cms_profile_is_text($v)?cms_text_version($v['value'],$v['text_i18n'],$locale,$v['field_type']==='textarea'?262144:16384):$v['value'];
        }
        $items=[];
        foreach($rows['items'] as $p) {
            $item=['id'=>(string)$p['id'],'title'=>$p['title'],'description'=>$p['description'],'summary'=>$p['description'],'fields'=>[],
                'href'=>cms_block_url(sps_site_page_path($page->id),(int)$block['id'],1,['pi_'.$block['id']=>(string)$p['id']]).'#block-'.$block['id']];
            foreach($fields as $f) {
                $value=$values[$p['id']][$f['id']]??'';
                if ($value==='') continue;
                $href=null;$image=false;
                if (in_array($f['field_type'],['file','image'],true)) {
                    try {$href=cms_profile_file_value($value,$f['field_type']);} catch(Throwable $e) {continue;}
                    $image=$f['field_type']==='image';
                } elseif ($f['field_type']==='url') {
                    try {$href=cms_profile_value($f,$value);}catch(Throwable $e){continue;}
                } elseif ($f['field_type']==='boolean') $value=cms_mt('experts',$value==='1'?'yes':'no','',$locale);
                $item['fields'][]=['label'=>$f['label'],'value'=>$value,'href'=>$href,'image'=>$image];
            }
            $items[]=$item;
        }
        $path=sps_site_page_path($page->id);
        return ['title'=>$cfg['title']!==''?$cfg['title']:cms_profile_label($collection['labels_json'],cms_content_locale()),
            'items'=>$items,'number'=>$rows['number'],'pages'=>$rows['pages'],'detail'=>$selected!==null,
            'back'=>cms_block_url($path,(int)$block['id'],1,['pi_'.$block['id']=>null]).'#block-'.$block['id'],
            'previous'=>$rows['number']>1?cms_block_url($path,$block['id'],$rows['number']-1):null,
            'next'=>$rows['number']<$rows['pages']?cms_block_url($path,$block['id'],$rows['number']+1):null];
    }
];
