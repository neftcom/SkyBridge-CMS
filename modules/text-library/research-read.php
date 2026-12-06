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
function mod_text_library__research_edition(PDO $db,array $study,int $id): ?array {
    $e=mod_text_library__row($db,'edition',$id);
    if(!$e||$e['state']!=='published'||((int)$study['work_id']!==0&&(int)$e['work_id']!==(int)$study['work_id'])) return null;
    $w=mod_text_library__row($db,'work',(int)$e['work_id']);
    if(!$w||($study['collection']!==''&&$w['collection']!==$study['collection'])) return null;
    $wm=mod_text_library__work_model($db,$w);
    if(!$wm) return null;
    $g=cms_query($db,'SELECT generation FROM mod_text_library__ai_grants WHERE edition_id=? AND edition_revision=?',[$id,$e['revision']])->fetchColumn();
    return $g===false?null:[$e,$w,$wm,(string)$g];
}
function mod_text_library__research_source(PDO $db,array $study,array $s,?array $ed=null,array &$cache=[]): ?array {
    $ed??=mod_text_library__research_edition($db,$study,(int)$s['edition_id']);
    if(!$ed||mod_text_library__visible_path($db,$s,$cache)===null) return null;
    [$e,$w,$wm,$generation]=$ed;
    if((int)$e['id']!==(int)$s['edition_id']) return null;
    $src=$s['entry_id']===null?null:mod_text_library__public_source($db,$s);
    if($s['entry_revision']!==null&&$src===null) return null;
    $body=$src===null?'':cms_html_plain_text($src['source']['body']);
    $p=['work'=>(int)$w['id'],'edition'=>(int)$e['id'],'section'=>(int)$s['id'],'parent'=>(int)($s['parent_id']??0),'position'=>(int)$s['position'],
        'edition_revision'=>(int)$e['revision'],'section_revision'=>(int)$s['revision'],'entry_revision'=>(int)($s['entry_revision']??0),
        'title'=>$wm['title'].' · '.$e['title'],'label'=>$s['label'],'reference'=>$s['reference'],'language'=>$e['language'],'kind'=>$e['kind'],
        'pages'=>max(1,(int)ceil(strlen($body)/MOD_TEXT_LIBRARY_AI_WINDOW)),'has_text'=>$body!==''];
    $p['source_token']=mod_text_library__ai_hash([$p,$generation,(int)$w['revision'],hash('sha256',$body)]);
    return ['source'=>$p,'body'=>$body,'entry'=>$src['source']??null];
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
        foreach(cms_query($db,$sql.' ORDER BY w.id,e.id',$args) as $row) {
            $ed=mod_text_library__research_edition($db,$study,(int)$row['id']);
            if(!$ed) continue;[$e,$w,$wm]=$ed;
            yield ['work'=>(int)$w['id'],'edition'=>(int)$e['id'],'edition_revision'=>(int)$e['revision'],
                'title'=>$wm['title'].' · '.$e['title'],'author'=>$w['author'],'kind'=>$e['kind'],'language'=>$e['language']];
        }
    })();
    return mod_text_library__research_page($rows,$page);
}
function mod_text_library__research_search(PDO $db,array $study,string $query,int $page): array {
    $terms=sps_search_terms($query);
    if(!$terms) throw new InvalidArgumentException('Search words required.');
    $rows=(static function()use($db,$study,$terms): iterable {
        $eds=[];$cache=[];
        foreach(mod_text_library__index_candidates($db,$study['collection'],(int)$study['work_id'],0,$terms,true) as $s) {
            $eid=(int)$s['edition_id'];
            if(!array_key_exists($eid,$eds)) $eds[$eid]=mod_text_library__research_edition($db,$study,$eid);
            if(!$eds[$eid]||!($p=mod_text_library__research_source($db,$study,$s,$eds[$eid],$cache))) continue;
            [$e,$w,$wm]=$eds[$eid];
            $fold=sps_search_fold(mod_text_library__index_text($s,$w,$e,$p['entry'],['title'=>$wm['title']]));
            foreach($terms as $term) if(!str_contains($fold,$term)) continue 2;
            yield $p['source'];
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
        foreach(cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id=? AND parent_id IS ? ORDER BY position,id',[$edition,$parent?:null]) as $s)
            if($p=mod_text_library__research_source($db,$study,$s,$ed,$cache)) yield $p['source'];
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
