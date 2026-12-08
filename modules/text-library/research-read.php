<?php
require_once __DIR__.'/ai.php';
require_once dirname(__DIR__,2).'/system/core/block-actor.php';
require_once dirname(__DIR__,2).'/system/core/site-section-routes.php';

function mod_text_library__study_row(PDO $db,int $actor,int $id): ?array {
    return cms_query($db,'SELECT * FROM mod_text_library__studies WHERE id=? AND account_id=?',[$id,$actor])->fetch()?:null;
}
function mod_text_library__study_placement(PDO $db,array $study,int $actor): array {
    mod_text_library__transaction($db);
    $block=cms_query($db,"SELECT * FROM core_page_blocks WHERE id=? AND revision=? AND enabled=1 AND module_id='text-library'",[$study['block_id'],$study['block_revision']])->fetch();
    $user=$GLOBALS['User']??null;
    if(!$block||!is_object($user)||($user->id??null)!==$actor||($GLOBALS['cms_host']['origin']??null)!==$study['origin']) throw new DomainException('Study placement unavailable.');
    $block['config']=json_decode($block['config_json'],true,32,JSON_THROW_ON_ERROR);
    $block['requested_action']='library_research_step';
    if(!cms_block_actor_current($db,$block,$user)||!cms_content_page_scope_allowed($db,$block['page_uid'],$actor,cms_site_section_host_key())) throw new DomainException('Study access denied.');
    $fixed=mod_text_library__collection($block['config']['collection']??'');
    if($fixed!==''&&$fixed!==$study['collection']) throw new DomainException('Study collection changed.');
    return $block;
}
function mod_text_library__research_scope(PDO $db,int $actor,int $id): array {
    mod_text_library__transaction($db);
    $s=mod_text_library__study_row($db,$actor,$id);
    if(!$s) throw new DomainException('Study unavailable.');
    mod_text_library__study_placement($db,$s,$actor);
    cms_ai_assert_stamp('text-library','library-research',$s['provider_stamp']);
    if(!hash_equals($s['prompt_revision'],sps_ai_prompt('library-research',$s['locale'])['revision'])) throw new DomainException('Research prompt changed.');
    return $s;
}
// The same current published edition, work visibility and exact AI grant
// predicates are used for scalar, catalogue and search/section projections.
function mod_text_library__research_editions(PDO $db,array $study,array $ids): array {
    mod_text_library__transaction($db);$out=[];
    foreach(array_chunk(array_values(array_unique(array_map('intval',$ids))),128) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        $sql="SELECT e.*,g.generation AS grant_generation FROM mod_text_library__editions e
            JOIN mod_text_library__ai_grants g ON g.edition_id=e.id AND g.edition_revision=e.revision
            WHERE e.state='published' AND e.id IN ($in)";
        if((int)$study['work_id']!==0) {$sql.=' AND e.work_id=?';$batch[]=(int)$study['work_id'];}
        $rows=cms_query($db,$sql,$batch)->fetchAll();
        $works=mod_text_library__rows($db,'work',array_column($rows,'work_id'));
        if($study['collection']!=='')
            $works=array_filter($works,static fn($w)=>$w['collection']===$study['collection']);
        $models=mod_text_library__work_models($db,array_values($works));
        foreach($rows as $e) {
            $wid=(int)$e['work_id'];
            if(!isset($works[$wid],$models[$wid])) continue;
            $generation=(string)$e['grant_generation'];unset($e['grant_generation']);
            $out[(int)$e['id']]=[$e,$works[$wid],$models[$wid],$generation];
        }
    }
    return $out;
}
function mod_text_library__research_edition(PDO $db,array $study,int $id): ?array {
    return mod_text_library__research_editions($db,$study,[$id])[$id]??null;
}
function mod_text_library__research_projection(array $s,array $ed,?array $src): ?array {
    [$e,$w,$wm,$generation]=$ed;
    if((int)$e['id']!==(int)$s['edition_id']||($s['entry_revision']!==null&&$src===null)) return null;
    $body=$src===null?'':cms_html_plain_text($src['source']['body']);
    $p=['work'=>(int)$w['id'],'edition'=>(int)$e['id'],'section'=>(int)$s['id'],'parent'=>(int)($s['parent_id']??0),'position'=>(int)$s['position'],
        'edition_revision'=>(int)$e['revision'],'section_revision'=>(int)$s['revision'],'entry_revision'=>(int)($s['entry_revision']??0),
        'title'=>$wm['title'].' · '.$e['title'],'label'=>$s['label'],'reference'=>$s['reference'],'language'=>$e['language'],'kind'=>$e['kind'],
        'pages'=>max(1,(int)ceil(strlen($body)/MOD_TEXT_LIBRARY_AI_WINDOW)),'has_text'=>$body!==''];
    $p['source_token']=mod_text_library__ai_hash([$p,$generation,(int)$w['revision'],hash('sha256',$body)]);
    return ['source'=>$p,'body'=>$body,'entry'=>$src['source']??null];
}
// The caller's edition set has already passed the live study/grant check.
// Reuse the public reader's ancestor/source batch; never cache text, grants
// or source tokens between snapshots.
function mod_text_library__research_sources(PDO $db,array $sections,array $editions,array &$cache): array {
    mod_text_library__transaction($db);
    if(count($sections)>128) throw new InvalidArgumentException('Library research batch too large.');
    $eligible=array_values(array_filter($sections,static fn($s)=>isset($editions[(int)$s['edition_id']])));
    $visible=mod_text_library__visibility_batch($db,$eligible,$cache,true);$out=[];
    foreach($eligible as $s) {
        $id=(int)$s['id'];
        if(!isset($visible['paths'][$id])) continue;
        $src=$s['entry_id']===null?null:($visible['sources'][mod_text_library__source_key($s)]??null);
        $p=mod_text_library__research_projection($s,$editions[(int)$s['edition_id']],$src);
        if($p!==null) $out[$id]=$p;
    }
    return $out;
}
function mod_text_library__research_source(PDO $db,array $study,array $s,?array $ed=null,array &$cache=[]): ?array {
    $id=(int)$s['edition_id'];
    $ed??=mod_text_library__research_edition($db,$study,$id);
    if(!$ed) return null;
    return mod_text_library__research_sources($db,[$s],[$id=>$ed],$cache)[(int)$s['id']]??null;
}
function mod_text_library__research_page(iterable $rows,int $page): array {
    // All candidates pass current rights before the shared paginator counts.
    $p=mod_text_library__page($rows,$page,12);
    return ['items'=>$p['items'],'number'=>$p['number'],'pages'=>$p['pages']];
}
function mod_text_library__research_catalog(PDO $db,array $study,int $page): array {
    $rows=(static function()use($db,$study): iterable {
        $sql="SELECT e.id FROM mod_text_library__editions e JOIN mod_text_library__works w ON w.id=e.work_id JOIN mod_text_library__ai_grants g ON g.edition_id=e.id AND g.edition_revision=e.revision WHERE e.state='published'";
        $args=[];
        if($study['collection']!=='') {$sql.=' AND w.collection=?';$args[]=$study['collection'];}
        if((int)$study['work_id']!==0) {$sql.=' AND w.id=?';$args[]=(int)$study['work_id'];}
        foreach(mod_text_library__batches(cms_query($db,$sql.' ORDER BY w.id,e.id',$args)) as $batch) {
            $editions=mod_text_library__research_editions($db,$study,array_column($batch,'id'));
            foreach($batch as $row) {
                $ed=$editions[(int)$row['id']]??null;
                if(!$ed) continue;[$e,$w,$wm]=$ed;
                yield ['work'=>(int)$w['id'],'edition'=>(int)$e['id'],'edition_revision'=>(int)$e['revision'],
                    'title'=>$wm['title'].' · '.$e['title'],'author'=>$w['author'],'kind'=>$e['kind'],'language'=>$e['language']];
            }
        }
    })();
    return mod_text_library__research_page($rows,$page);
}
function mod_text_library__research_search(PDO $db,array $study,string $query,int $page): array {
    $terms=sps_search_terms($query);
    if(!$terms) throw new InvalidArgumentException('Search words required.');
    $rows=(static function()use($db,$study,$terms): iterable {
        $cache=[];
        $rows=mod_text_library__index_candidates($db,$study['collection'],(int)$study['work_id'],0,$terms,true);
        foreach(mod_text_library__batches($rows) as $batch) {
            $eds=mod_text_library__research_editions($db,$study,array_column($batch,'edition_id'));
            $sources=mod_text_library__research_sources($db,$batch,$eds,$cache);
            foreach($batch as $s) {
                $p=$sources[(int)$s['id']]??null;
                if(!$p) continue;
                [$e,$w,$wm]=$eds[(int)$s['edition_id']];
                $fold=sps_search_fold(mod_text_library__index_text($s,$w,$e,$p['entry'],['title'=>$wm['title']]));
                foreach($terms as $term) if(!str_contains($fold,$term)) continue 2;
                yield $p['source'];
            }
        }
    })();
    return mod_text_library__research_page($rows,$page);
}
function mod_text_library__research_sections(PDO $db,array $study,int $edition,int $parent,int $page): array {
    $ed=mod_text_library__research_edition($db,$study,$edition);
    if(!$ed||$parent<0) throw new DomainException('Edition unavailable.');
    $cache=[];
    if($parent) {
        $s=mod_text_library__row($db,'section',$parent);
        if(!$s||(int)$s['edition_id']!==$edition||!mod_text_library__research_source($db,$study,$s,$ed,$cache)) throw new DomainException('Parent unavailable.');
    }
    $rows=(static function()use($db,$study,$edition,$parent,$ed,&$cache): iterable {
        $rows=cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id=? AND parent_id IS ? ORDER BY position,id',[$edition,$parent?:null]);
        foreach(mod_text_library__batches($rows) as $batch) {
            $sources=mod_text_library__research_sources($db,$batch,[$edition=>$ed],$cache);
            foreach($batch as $s) if(isset($sources[(int)$s['id']])) yield $sources[(int)$s['id']]['source'];
        }
    })();
    return mod_text_library__research_page($rows,$page);
}
function mod_text_library__research_read(PDO $db,array $study,int $section,string $token,int $page): array {
    $s=mod_text_library__row($db,'section',$section);
    $p=$s?mod_text_library__research_source($db,$study,$s):null;
    if(!$p||!cms_ai_hex($token,64)||!hash_equals($p['source']['source_token'],$token)||!$p['source']['has_text']) throw new DomainException('Text source unavailable or changed.');
    $w=mod_text_library__ai_window($p['body'],$page);
    if($w['text']==='') throw new DomainException('Empty text window.');
    return ['source'=>$p['source'],'page'=>$page,'start'=>$w['start'],'end'=>$w['end'],'text'=>$w['text']];
}
function mod_text_library__research_dispatch(PDO $db,array $study,string $op,array $in): array {
    return match($op) {
        'module.text-library.research_catalog'=>mod_text_library__research_catalog($db,$study,$in['page']),
        'module.text-library.research_search'=>mod_text_library__research_search($db,$study,$in['query'],$in['page']),
        'module.text-library.research_sections'=>mod_text_library__research_sections($db,$study,$in['edition'],$in['parent'],$in['page']),
        'module.text-library.research_read'=>mod_text_library__research_read($db,$study,$in['section'],$in['source_token'],$in['page']),
        default=>throw new DomainException('Research operation unavailable.')
    };
}
function mod_text_library__research_export(PDO $db,array $inputs,?int $actor,string $op): array {
    if($actor===null) throw new DomainException('Account required.');
    $out=[];
    foreach($inputs as $in) {
        $study=mod_text_library__research_scope($db,$actor,$in['study']);
        $out[]=mod_text_library__research_dispatch($db,$study,$op,$in);
    }
    return $out;
}
