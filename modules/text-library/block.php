<?php
require_once __DIR__.'/notes.php';
// Optional generic collection labels are placement settings, not a module taxonomy.
function mod_text_library__labels($raw): array {
    $raw=cms_plain_text($raw,32768,true);$out=[];
    foreach(explode("\n",str_replace(["\r\n","\r"],"\n",$raw)) as $line) {
        if(trim($line)==='') continue;
        $parts=explode('|',$line,2);
        if(count($parts)!==2) throw new InvalidArgumentException('Use collection-key|Label.');
        $key=mod_text_library__collection(trim($parts[0]));$label=cms_plain_text(trim($parts[1]),512);
        if($key===''||isset($out[$key])) throw new InvalidArgumentException('Duplicate or empty collection key.');
        $out[$key]=$label;
    }
    return $out;
}
function mod_text_library__url(string $path,int $id,string $collection,int $work=0,int $edition=0,int $section=0,string $q='',int $number=1,int $comparison=1): string {
    $base=cms_block_url($path,$id,$number);$params=[];
    foreach(['tlc'=>$collection,'tlw'=>$work,'tle'=>$edition,'tls'=>$section,'tlq'=>$q,'tlp'=>$comparison>1?$comparison:0] as $k=>$v) if($v!==''&&$v!==0) $params[$k.'_'.$id]=$v;
    return $base.($params?(str_contains($base,'?')?'&':'?').http_build_query($params,'','&',PHP_QUERY_RFC3986):'').'#block-'.$id;
}
return [
    'options'=>static fn()=>[],
    'fields'=>static fn(array $o)=>[
        ['key'=>'size','label'=>cms_t('j0478'),'type'=>'number','min'=>1,'max'=>50,'default'=>20,'required'=>true],
        ['key'=>'collection','label'=>cms_mt('text-library','collection'),'type'=>'text','default'=>'','required'=>false],
        ['key'=>'collection_labels','label'=>cms_mt('text-library','collection_labels'),'type'=>'textarea','default'=>'','required'=>false]],
    'validate'=>static function($c): array {
        if(!is_array($c)) throw new InvalidArgumentException('Invalid library block.');
        $labels=mod_text_library__labels($c['collection_labels']??'');
        return ['title'=>cms_plain_text($c['title']??'',4096,true),'size'=>cms_block_bounded_int($c['size']??null,1,50,20),'collection'=>mod_text_library__collection($c['collection']??''),
            'collection_labels'=>implode("\n",array_map(static fn($k,$v)=>$k.'|'.$v,array_keys($labels),array_values($labels)))];
    },
    'requests'=>static function(array $block,object $page): array {
        $id=(int)$block['id'];$fixed=mod_text_library__collection($block['config']['collection']??'');
        return ['library'=>['operation'=>'module.text-library.browse','input'=>[
            'collection'=>$fixed!==''?$fixed:mod_text_library__collection($_GET['tlc_'.$id]??''),
            'work'=>mod_text_library__integer($_GET['tlw_'.$id]??0),'edition'=>mod_text_library__integer($_GET['tle_'.$id]??0),'section'=>mod_text_library__integer($_GET['tls_'.$id]??0),
            'q'=>cms_plain_text($_GET['tlq_'.$id]??'',480,true),'number'=>cms_block_number($id),'comparison'=>cms_block_number($id,'tlp_'),'size'=>cms_block_bounded_int($block['config']['size']??null,1,50,20)]]];
    },
    'read_models'=>'mod_text_library__notes_render',
    'action'=>'mod_text_library__note_action',
    'model'=>static function(array $block,object $page,array $data): array {
        $id=(int)$block['id'];$m=$data['library'];$private=$data['placement']['model']??null;$m['private_note']=isset($private['target'])?$private:null;$m['research']=$private['research']??null;unset($m['private_note']['research']);$path=sps_site_page_path($page->id);$c=$m['collection'];
        foreach(['work','edition','section'] as $k) $m[$k]=$m[$k][0]??null;
        $w=$m['work']['id']??0;$e=$m['edition']['id']??0;$s=$m['section']['id']??0;
        $link=static fn(int $w=0,int $e=0,int $s=0,string $q='',int $n=1,int $p=1)=>mod_text_library__url($path,$id,$c,$w,$e,$s,$q,$n,$p);
        $m['title']=$block['config']['title']!==''?$block['config']['title']:cms_mt('text-library','title');
        $fixed=$block['config']['collection']??'';$labels=mod_text_library__labels($block['config']['collection_labels']??'');
        $m['catalog_url']=mod_text_library__url($path,$id,$fixed);$m['collections']=[];
        if($fixed==='') foreach($labels as $key=>$label) $m['collections'][]=['label'=>$label,'url'=>mod_text_library__url($path,$id,$key),'selected'=>$key===$c];
        $m['work_url']=$link($w);$m['edition_url']=$link($w,$e);$m['section_url']=$link($w,$e,$s);$m['search_path']=$path;
        if($m['research']!==null) {
            $base=cms_block_url($path,$id,1);
            $studyLink=static function(int $study=0,int $p=1,int $fp=1)use($base,$id): string {
                $params=[];if($study) $params['tlstudy_'.$id]=$study;if($p>1) $params['tlsp_'.$id]=$p;if($fp>1) $params['tlfp_'.$id]=$fp;
                return $base.($params?(str_contains($base,'?')?'&':'?').http_build_query($params,'','&',PHP_QUERY_RFC3986):'').'#block-'.$id;
            };
            $research=&$m['research'];$research['collection']=$c;$research['work']=$w;$research['work_title']=$m['work']['title']??'';
            $list=&$research['studies'];
            foreach($list['items'] as &$row) $row['url']=$studyLink((int)$row['id'],$list['number']);unset($row);
            $list['links']=cms_block_page_links($list['number'],$list['pages'],static fn(int $p)=>$studyLink(0,$p));unset($list);
            if($research['selected']!==null) {
                $selected=&$research['selected'];$findings=&$selected['findings'];
                foreach($findings['items'] as &$finding) {
                    $src=$finding['source'];$finding['url']=mod_text_library__url($path,$id,$selected['collection'],$src['work'],$src['edition'],$src['section']);
                }unset($finding);
                $findings['links']=cms_block_page_links($findings['number'],$findings['pages'],static fn(int $p)=>$studyLink($selected['id'],1,$p));
                unset($selected,$findings);
            }
            unset($research);
        }
        foreach($m['works'] as &$row) {$row['url']=$link($row['id']);$row['collection_label']=$labels[$row['collection']]??$row['collection'];}unset($row);
        foreach($m['editions'] as &$row) $row['url']=$link($w,$row['id']);unset($row);
        foreach(['sections','breadcrumbs'] as $key) {foreach($m[$key] as &$row) $row['url']=$link($w,$e,$row['id']);unset($row);}
        foreach($m['hits'] as &$row) $row['url']=$link($row['work_id'],$row['section']['edition_id'],$row['section']['id']);unset($row);
        foreach($m['readings'] as &$row) $row['url']=$link($w,$row['edition']['id'],$row['section']['id']);unset($row);
        // Combine the typed public reader with the private placement result.
        // Never put note or AI request rows into the public browse API.
        if($m['mode']==='reader'&&!empty($m['private_note']['form']['allowed'])&&$m['readings']) {
            $private=$m['private_note'];$target=mod_text_library__ai_target($m);
            if($private['target']===$target) {
                $options=mod_text_library__ai_options($m['readings'],$private['ai_grants']??[]);
                if(!empty($private['ai_stamp'])&&$options) {
                    $m['ai_reading']=['form'=>$private['form'],'target'=>$target,'comparison'=>$m['comparison'],
                        'offer'=>mod_text_library__ai_offer($target,$m['comparison'],$options,$private['ai_stamp']),'request_key'=>bin2hex(random_bytes(16)),
                        'options'=>array_values(array_map(static fn($o)=>array_intersect_key($o,array_flip(['id','title','citation','pages','relation'])),$options))];
                }
                if(isset($private['ai_row'])) {
                    $r=mod_text_library__ai_result_model($private['ai_row'],$target,$m['comparison'],$options,$m['readings']);
                    if($r!==null) {
                        $r['phase']=$private['ai_row']['phase'];
                        if($r['result']!==null) {
                            foreach($r['result']['sources'] as &$source) $source['url']=$link($w,$source['edition'],$source['section']);
                            unset($source);
                        }
                        $m['ai_result']=$r;
                    }
                }
            }
        }
        unset($m['private_note']['ai_grants'],$m['private_note']['ai_row'],$m['private_note']['ai_stamp']);
        $url=static fn(int $n)=>$link($w,$e,$s,$m['q'],$n,$m['comparison']);$n=$m['number'];$pages=$m['pages'];$p=$m['comparison'];
        return $m+['page_links'=>cms_block_page_links($n,$pages,$url),'previous'=>$n>1?$url($n-1):null,'next'=>$n<$pages?$url($n+1):null,
            'compare_previous'=>$p>1?$link($w,$e,$s,'',$n,$p-1):null,'compare_next'=>$p<$m['comparison_pages']?$link($w,$e,$s,'',$n,$p+1):null];
    }
];
