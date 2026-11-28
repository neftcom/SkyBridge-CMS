<?php
require_once dirname(__DIR__,2).'/system/core/blocks.php';
require_once dirname(__DIR__,2).'/system/core/material-browse.php';
require_once dirname(__DIR__,2).'/system/content-visibility.php';
require_once dirname(__DIR__,2).'/system/publication-links.php';
require_once dirname(__DIR__,2).'/system/public-media.php';
require_once __DIR__.'/catalog.php';

function cms_material_modules(): array {return ['newstape','jobs','scientific','events','documents','advantages','gratitude'];}
function cms_material_index(PDO $db,string $module): ?string {
    if (!in_array($module,cms_material_modules(),true)) throw new InvalidArgumentException('Unknown material module.');
    $a=cms_store_address(sps_module_data($module).'/list.dat');
    return cms_store_tables($db,$a)[1]??null;
}
// Query only the visible page of an index, not the entire catalog in PHP.
function cms_material_rows(string $module,int $number,int $size,string $order='newest',?string $selected=null,string $scope='catalog',array $filter=[]): array {
    $out=['items'=>[],'number'=>1,'pages'=>1,'total'=>0];
    $db=cms_db_exists()?cms_db():null;
    if (!$db||!($table=cms_material_index($db,$module))) return $out;
    $args=['module:'.$module,'list.dat'];
    [$predicate,$scopeArgs]=cms_catalog_row_predicate($module,$scope);
    $where='r.space=? AND r.record_key=? AND '.$predicate;
    $args=array_merge($args,$scopeArgs);
    if (($column=sps_content_visibility_column($module))!==null)
        $where.=" AND coalesce(trim(json_extract(fields_json,'$[".$column."]')),'')<>'hidden'";
    if ($selected!==null) {
        $where.=' AND r.item_id=?';$args[]=$selected;
    } elseif ($filter) {
        [$browse,$browseArgs]=cms_meta_browse_predicate($module,$filter);
        $where.=' AND '.$browse;$args=array_merge($args,$browseArgs);
    }
    $total=(int)cms_query($db,'SELECT count(*) FROM '.$table.' r WHERE '.$where,$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$number=max(1,min($number,$pages));
    $direction=$order==='oldest'?'ASC':'DESC';
    $rows=cms_query($db,'SELECT r.item_id,r.fields_json FROM '.$table.' r WHERE '.$where.' ORDER BY r.position '.$direction.',r.item_id '.$direction.' LIMIT ? OFFSET ?',[...$args,$size,($number-1)*$size])->fetchAll();
    foreach($rows as $item) {
        $fields=json_decode($item['fields_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($fields)||!array_is_list($fields)||($fields[0]??null)!==$item['item_id']) throw new RuntimeException('Invalid material index.');
        $out['items'][]=$fields;
    }
    return array_replace($out,['number'=>$number,'pages'=>$pages,'total'=>$total]);
}
function cms_material_url($value): string {
    if (!is_string($value)) return '';
    $url=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if (str_starts_with($url,'/files/')) {
        require_once dirname(__DIR__,2).'/system/storage/media-access.php';
        $relative=sps_media_ref_path($url);
        if ($relative==='') return '';
        try {
            $file=sps_data_path('media/'.$relative);
            if (!is_file($file)||realpath($file)!==$file) return '';
            return '/files/'.implode('/',array_map('rawurlencode',explode('/',$relative)));
        } catch(Throwable $e) {return '';}
    }
    return sps_publication_external_url($url);
}
function cms_material_href(string $pagePath,int $block,string $id): string {
    return cms_local_path($pagePath.'?'.http_build_query(['pi_'.$block=>$id],'','&',PHP_QUERY_RFC3986),cms_content_locale());
}
function cms_material_item(string $module,array $row,bool $detail=false): ?array {
    if (!sps_content_row_public($module,$row)||!sps_content_id_valid($row[0]??null)) return null;
    $id=$row[0];$dir=sps_module_data($module);
    $title=sps_text($row[1]??'');$date='';$body='';$summary='';$photo='';$refs=[];
    if ($module==='events') {
        $raw=sps_record_read_bytes($dir.'/cfg_'.$id.'.dat',true);
        $text=sps_record_read_bytes($dir.'/content_'.$id.'.dat',true);
        if ($raw===null||$text===null) return null;
        $event=sps_event_record_decode($raw);
        $title=sps_text($event['name_event']);$date=sps_text($event['data_event']);$photo=$event['link_img'];
        $body=sps_competence_public_html($text,false);$refs=[$event['link_file'],$event['link_source']];
    } elseif (in_array($module,['newstape','jobs','scientific'],true)) {
        $raw=sps_record_read_bytes($dir.'/txt-'.$id.'.dat',true);
        if ($raw===null) return null;
        $article=sps_article_decode($raw);$view=sps_article_public_view($article);
        $body=$view['html'];$summary=$view['summary']?:$view['teaser'];
        $date=$module==='jobs'?'':sps_text($row[2]??'');$photo=$row[$module==='jobs'?3:5]??'';
        $refs=$module==='jobs'?[$row[2]??'']:[$row[3]??'',$row[4]??''];
        if ($module==='newstape') {
            require_once dirname(__DIR__).'/newstape/attachments.php';
            $refs=array_merge($refs,[$row[6]??''],sps_news_attachments_from_row($row));
        }
    } elseif ($module==='documents') {
        $body=sps_competence_public_html(sps_record_read_bytes($dir.'/txt-'.$id.'.dat',true)??'',false);
        $refs=[$row[2]??''];
    } elseif ($module==='advantages') {
        $photo=$row[2]??'';
    } elseif ($module==='gratitude') {
        $photo=$row[2]??'';$refs=[$row[3]??''];
    }
    if ($summary==='') {
        $summary=sps_article_plain($body);
        if (function_exists('mb_substr')&&mb_strlen($summary,'UTF-8')>280) $summary=mb_substr($summary,0,280,'UTF-8').'…';
    }
    $files=[];
    foreach($refs as $ref) if (($url=cms_material_url($ref))!=='') {
        $path=parse_url($url,PHP_URL_PATH);$label=is_string($path)?rawurldecode(basename($path)):'';
        $files[$url]=['url'=>$url,'label'=>$label!==''?$label:$url];
    }
    $image='';
    if (is_string($photo)&&str_starts_with(html_entity_decode($photo,ENT_QUOTES|ENT_HTML5,'UTF-8'),'/files/'))
        $image=sps_public_media_file(html_entity_decode($photo,ENT_QUOTES|ENT_HTML5,'UTF-8'),['png','jpg','jpeg','gif','webp'],false);
    return ['id'=>$id,'title'=>$title,'date'=>$date,'summary'=>$summary,'image'=>$image,'files'=>array_values($files),
        'body'=>$detail?sps_publication_local_media_html($body):''];
}
function cms_material_contract(string $module): array {
    if (!in_array($module,cms_material_modules(),true)) throw new InvalidArgumentException('Unknown material module.');
    return [
        'search'=>static function(PDO $db,array $block,string $kind) use($module): iterable {
            $type=array_key_first(cms_module_capabilities($module)['search']['types']);
            if ($kind!=='all'&&$kind!==$type) return;
            $table=cms_material_index($db,$module);
            if (!$table) return;
            [$predicate,$scopeArgs]=cms_catalog_row_predicate($module,$block['config']['catalog']);
            $sql='SELECT r.item_id,r.fields_json FROM '.$table.' r WHERE r.space=? AND r.record_key=? AND '.$predicate.' ORDER BY r.position,r.item_id';
            $dir=sps_module_data($module);
            foreach(cms_query($db,$sql,['module:'.$module,'list.dat',...$scopeArgs]) as $row) {
                $fields=json_decode($row['fields_json'],true,32,JSON_THROW_ON_ERROR);
                if (!is_array($fields)||($fields[0]??null)!==$row['item_id']) continue;
                $item=cms_material_item($module,$fields,true);
                if (!$item) continue;
                $files=$item['files'];
                if (function_exists('sps_media_html_paths')) foreach(sps_media_html_paths($item['body']) as $path)
                    $files[]=['url'=>cms_media_url($path),'label'=>''];
                $modified=0;
                if ($module==='events') $modified=max((int)cms_record_time($dir.'/cfg_'.$item['id'].'.dat'),(int)cms_record_time($dir.'/content_'.$item['id'].'.dat'));
                elseif (in_array($module,['newstape','jobs','scientific','documents'],true)) $modified=(int)cms_record_time($dir.'/txt-'.$item['id'].'.dat');
                $text=sps_search_plain($item['body']);
                foreach(cms_meta_public_values($db,$module,[$item['id']])[$item['id']]??[] as $attribute)
                    $text.="\n".$attribute['label'].': '.$attribute['value'];
                yield ['kind'=>$type,'params'=>['pi'=>$item['id']],'title'=>$item['title'],'modified'=>$modified,
                    'summary'=>$item['summary'],'text'=>$text,'files'=>$files];
            }
        },
        'options'=>static fn()=>['catalogs'=>cms_catalog_options($module)],
        'scope'=>static fn(array $c): string=>cms_catalog_scope($c['catalog']),
        'fields'=>static fn(array $o)=>[
            ['key'=>'catalog','label'=>cms_t('catalog'),'type'=>'select','options'=>$o['catalogs'],'default'=>'catalog','required'=>true],
            ['key'=>'size','label'=>cms_t('records_per_page'),'type'=>'number','min'=>1,'max'=>200,'default'=>20,'required'=>true],
            ['key'=>'order','label'=>cms_t('material_order'),'type'=>'select','options'=>['newest'=>cms_t('material_newest'),'oldest'=>cms_t('material_oldest')],'default'=>'newest','required'=>true],
            ['key'=>'show_summary','label'=>cms_t('material_summary'),'type'=>'checkbox','default'=>1],
            ['key'=>'show_date','label'=>cms_t('material_date'),'type'=>'checkbox','default'=>1],
            ['key'=>'show_image','label'=>cms_t('material_image'),'type'=>'checkbox','default'=>0],
            ['key'=>'show_filters','label'=>cms_t('material_show_filters'),'type'=>'checkbox','default'=>1],
            ['key'=>'show_fields','label'=>cms_t('material_show_fields'),'type'=>'checkbox','default'=>0]
        ],
        'validate'=>static function($c) use($module): array {
            if (!is_array($c)) throw new InvalidArgumentException('Invalid material block settings.');
            $order=$c['order']??'newest';
            if (!in_array($order,['newest','oldest'],true)) throw new InvalidArgumentException('Invalid material order.');
            $scope=cms_catalog_scope($c['catalog']??'catalog');
            if (!array_key_exists($scope,cms_catalog_options($module))) throw new InvalidArgumentException('Catalog not found.');
            $out=['catalog'=>$scope,'title'=>cms_plain_text($c['title']??'',4096,true),'size'=>cms_block_bounded_int($c['size']??null,1,200,20),'order'=>$order];
            foreach(['show_summary'=>1,'show_date'=>1,'show_image'=>0,'show_filters'=>1,'show_fields'=>0] as $key=>$default) {
                $value=$c[$key]??$default;
                if (!in_array($value,[0,1,'0','1'],true)) throw new InvalidArgumentException('Invalid display setting.');
                $out[$key]=(int)$value;
            }
            return $out;
        },
        'model'=>static function(array $block,object $page) use($module): ?array {
            $c=$block['config'];$id=(int)$block['id'];$path=sps_site_page_path($page->id);
            $db=cms_db_exists()?cms_db():null;$catalog=null;
            if ($db) {
                $catalog=cms_catalog_get($db,$module,$c['catalog']);
                if ($catalog!==null&&!(int)$catalog['public']) return null;
                if ($catalog===null&&$c['catalog']!=='catalog') return null;
            }
            $selected=$_GET['pi_'.$id]??null;
            if ($selected!==null&&!sps_content_id_valid($selected)) $selected='';
            $filter=null;
            if ($selected===null&&($c['show_filters']??1)&&$db&&$catalog) {
                $filter=cms_meta_browse_model($db,$module,$c['catalog'],$id,$_GET);
                if ($filter['categories']||$filter['fields']||$filter['invalid']) {
                    $filter['reset']=cms_block_url($path,$id,1,['mc_'.$id=>null,'mf_'.$id=>null,'mv_'.$id=>null,'pi_'.$id=>null]).'#block-'.$id;
                    parse_str(parse_url($filter['reset'],PHP_URL_QUERY)??'', $hidden);
                    $filter['hidden']=$hidden;$filter['action']=$path.'#block-'.$id;
                    $filter['names']=['category'=>'mc_'.$id,'field'=>'mf_'.$id,'value'=>'mv_'.$id];
                } else $filter=null;
            }
            $slice=cms_material_rows($module,cms_block_number($id),cms_block_bounded_int($c['size']??null,1,200,20),$c['order'],$selected,$c['catalog'],$filter??[]);
            $attributes=$db&&($selected!==null||($c['show_fields']??0))?cms_meta_public_values($db,$module,array_column($slice['items'],0)):[];
            $items=[];
            foreach($slice['items'] as $row) {
                if ($item=cms_material_item($module,$row,$selected!==null)) {
                    $item['href']=cms_block_url($path,$id,1,['pi_'.$id=>$item['id']]).'#block-'.$id;
                    $item['attributes']=$attributes[$item['id']]??[];
                    $items[]=$item;
                }
            }
            $catalogTitle=$catalog?cms_catalog_title($module,$catalog,cms_content_locale()):cms_mt($module,'title',$module,cms_content_locale());
            return ['title'=>$c['title']!==''?$c['title']:$catalogTitle,
                'items'=>$items,'filter'=>$filter,'detail'=>$selected!==null,'back'=>cms_block_url($path,$id,1,['pi_'.$id=>null]).'#block-'.$id,
                'show_summary'=>(bool)$c['show_summary'],'show_date'=>(bool)$c['show_date'],'show_image'=>(bool)$c['show_image']]
                +cms_block_pagination($path,$id,$slice['number'],$slice['pages']);
        }
    ];
}
