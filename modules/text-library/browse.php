<?php
require_once __DIR__.'/model.php';
require_once dirname(__DIR__,2).'/system/core/output-format.php';
require_once dirname(__DIR__,2).'/system/core/search-text.php';
// One snapshot, no copied document or authorization cache across requests.
function mod_text_library__work_model(PDO $db,array $w): ?array {
    $source=mod_text_library__public_source($db,$w);
    if(!$source||!cms_query($db,"SELECT 1 FROM mod_text_library__editions WHERE work_id=? AND state='published' LIMIT 1",[$w['id']])->fetchColumn()) return null;
    return ['id'=>(int)$w['id'],'kind'=>$w['kind'],'title'=>$source['source']['title'],'description'=>cms_html_plain_text($source['source']['summary']),'collection'=>$w['collection'],'author'=>$w['author'],'identifiers'=>$w['identifiers']];
}
function mod_text_library__edition_model(array $e): array {
    return ['id'=>(int)$e['id'],'work_id'=>(int)$e['work_id'],'title'=>$e['title'],'kind'=>$e['kind'],'language'=>$e['language'],'contributor'=>$e['contributor'],'bibliography'=>$e['bibliography'],'date_note'=>$e['date_note'],'source_url'=>$e['source_url'],'license'=>$e['license'],'attribution'=>$e['attribution'],'revision'=>(int)$e['revision'],'supersedes'=>(int)($e['supersedes']??0)];
}
function mod_text_library__section_model(array $s): array {
    return ['id'=>(int)$s['id'],'edition_id'=>(int)$s['edition_id'],'parent_id'=>(int)($s['parent_id']??0),'position'=>(int)$s['position'],'reference'=>$s['reference'],'label'=>$s['label'],'revision'=>(int)$s['revision']];
}
function mod_text_library__visible_path(PDO $db,array $s,array &$cache): ?array {
    $rows=mod_text_library__ancestors($db,(int)$s['edition_id'],(int)$s['id']);$by=array_column($rows,null,'id');$path=[];$id=(int)$s['id'];$seen=[];
    while($id!==0) {
        if(!isset($by[$id])||isset($seen[$id])) return null;
        $seen[$id]=true;$r=$by[$id];
        if($r['entry_revision']!==null) {
            $key=serialize([$r['entry_id'],$r['entry_revision']]);
            if(!array_key_exists($key,$cache)) $cache[$key]=mod_text_library__public_source($db,$r)!==null;
            if(!$cache[$key]) return null;
        }
        $path[]=mod_text_library__section_model($r);$id=(int)($r['parent_id']??0);
    }
    return array_reverse($path);
}
function mod_text_library__reading(PDO $db,array $s,array $e,string $relation,array &$cache): ?array {
    if($e['state']!=='published'||(int)$s['edition_id']!==(int)$e['id']||mod_text_library__visible_path($db,$s,$cache)===null) return null;
    $source=$s['entry_id']===null?null:mod_text_library__public_source($db,$s);
    if($s['entry_revision']!==null&&$source===null) return null;
    $text=$source===null?'':cms_html_plain_text($source['source']['body']);
    $files=$source===null?['files'=>[],'unavailable_files'=>0]:mod_text_library__files($db,$s,$source['source']);
    return ['section'=>mod_text_library__section_model($s),'edition'=>mod_text_library__edition_model($e),'relation'=>$relation,'text'=>$text,'entry_revision'=>(int)($s['entry_revision']??0),
        'citation'=>$e['title'].' · '.$s['reference'].' [E'.$e['id'].':'.$e['revision'].' / S'.$s['id'].':'.$s['revision'].($s['entry_revision']!==null?' / M'.$s['entry_revision']:'').']']+$files;
}
function mod_text_library__page(iterable $rows,int $number,int $size): array {
    return cms_iterable_pages($rows,[['number'=>$number,'size'=>$size]])[0];
}
function mod_text_library__browse(PDO $db,array $in): array {
    mod_text_library__transaction($db);$collection=mod_text_library__collection($in['collection']??'');$work=mod_text_library__integer($in['work']??0);$edition=mod_text_library__integer($in['edition']??0);$section=mod_text_library__integer($in['section']??0);
    $number=mod_text_library__integer($in['number']??1,1);$size=mod_text_library__integer($in['size']??20,1);$comparison=mod_text_library__integer($in['comparison']??1,1);
    if($size>50||($edition&&!$work)||($section&&!$edition)) throw new InvalidArgumentException('Invalid library window.');
    $q=$in['q']??'';$terms=$q===''?[]:sps_search_terms($q);if($q!==''&&!$terms) throw new InvalidArgumentException('Search words required.');
    $blank=['mode'=>'missing','collection'=>$collection,'work'=>null,'edition'=>null,'section'=>null,'works'=>[],'editions'=>[],'sections'=>[],'readings'=>[],'hits'=>[],'breadcrumbs'=>[],'number'=>1,'pages'=>1,'comparison'=>1,'comparison_pages'=>1,'q'=>$q];
    $cache=[];$w=null;$e=null;$s=null;
    if($work) {
        $w=mod_text_library__row($db,'work',$work);
        if(!$w||($collection!==''&&$w['collection']!==$collection)||!($wm=mod_text_library__work_model($db,$w))) return $blank;
        $blank['work']=$wm;
    }
    if($edition) {
        $e=mod_text_library__row($db,'edition',$edition);
        if(!$e||(int)$e['work_id']!==$work||$e['state']!=='published') return $blank;
        $blank['edition']=mod_text_library__edition_model($e);
    }
    if($section) {
        $s=mod_text_library__row($db,'section',$section);
        if(!$s||(int)$s['edition_id']!==$edition||($path=mod_text_library__visible_path($db,$s,$cache))===null) return $blank;
        $blank['section']=mod_text_library__section_model($s);$blank['breadcrumbs']=$path;
    }
    if($terms) {
        // First slice uses common normalization/excerpts and live sources;
        // no duplicate full-text index. Indexed corpus search is a follow-up.
        $rows=(static function()use($db,$collection,$work,$edition,$terms,&$cache): iterable {
            $sql="SELECT s.*,e.work_id FROM mod_text_library__sections s JOIN mod_text_library__editions e ON e.id=s.edition_id JOIN mod_text_library__works w ON w.id=e.work_id WHERE e.state='published'";$args=[];
            if($collection!=='') {$sql.=' AND w.collection=?';$args[]=$collection;}
            if($work) {$sql.=' AND e.work_id=?';$args[]=$work;}
            if($edition) {$sql.=' AND e.id=?';$args[]=$edition;}
            $works=[];
            foreach(cms_query($db,$sql.' ORDER BY e.work_id,e.id,s.id',$args) as $row) {
                $wid=(int)$row['work_id'];if(!array_key_exists($wid,$works)) $works[$wid]=mod_text_library__work_model($db,mod_text_library__row($db,'work',$wid));
                if(!$works[$wid]||mod_text_library__visible_path($db,$row,$cache)===null) continue;
                $src=$row['entry_id']===null?null:mod_text_library__public_source($db,$row);$body=$src===null?'':cms_html_plain_text($src['source']['body']);
                $text=$row['label']."\n".$row['reference']."\n".$body;$fold=sps_search_fold($text);
                foreach($terms as $term) if(!str_contains($fold,$term)) continue 2;
                yield ['work_id'=>$wid,'work_title'=>$works[$wid]['title'],'section'=>mod_text_library__section_model($row),'excerpt'=>sps_search_excerpt($text,$terms)];
            }
        })();$page=mod_text_library__page($rows,$number,$size);
        return array_replace($blank,['mode'=>'search','hits'=>$page['items'],'number'=>$page['number'],'pages'=>$page['pages']]);
    }
    if(!$work) {
        $rows=(static function()use($db,$collection): iterable {
            $sql='SELECT w.* FROM mod_text_library__works w JOIN core_content_entries e ON e.entry_id=w.entry_id'.($collection===''?'':' WHERE w.collection=?').' ORDER BY e.title,w.id';
            foreach(cms_query($db,$sql,$collection===''?[]:[$collection]) as $r) if($m=mod_text_library__work_model($db,$r)) yield $m;
        })();$page=mod_text_library__page($rows,$number,$size);
        return array_replace($blank,['mode'=>'catalog','works'=>$page['items'],'number'=>$page['number'],'pages'=>$page['pages']]);
    }
    if(!$edition) {
        $from=" FROM mod_text_library__editions WHERE work_id=? AND state='published'";
        $page=cms_query_page($db,'SELECT count(*)'.$from,'SELECT *'.$from.' ORDER BY id LIMIT ? OFFSET ?',[$work],$number,$size);
        return array_replace($blank,['mode'=>'editions','editions'=>array_map('mod_text_library__edition_model',$page['items']),'number'=>$page['number'],'pages'=>$page['pages']]);
    }
    $rows=(static function()use($db,$edition,$section,&$cache): iterable {
        foreach(cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id=? AND parent_id IS ? ORDER BY position,id',[$edition,$section?:null]) as $r)
            if(mod_text_library__visible_path($db,$r,$cache)!==null) yield mod_text_library__section_model($r);
    })();$page=mod_text_library__page($rows,$number,$size);
    $out=array_replace($blank,['mode'=>$section?'reader':'sections','sections'=>$page['items'],'number'=>$page['number'],'pages'=>$page['pages']]);
    if(!$section) return $out;
    $reading=mod_text_library__reading($db,$s,$e,'selected',$cache);if($reading===null) return $blank;
    // Explicit, many-to-many, revision-bound alignments. Matching labels alone
    // never imply textual equivalence, and hidden editions never enter counts.
    $others=(static function()use($db,$s,$e,&$cache): iterable {
        $id=(int)$s['id'];$rev=(int)$s['revision'];
        $sql='SELECT right_id AS other,right_revision AS wanted,relation FROM mod_text_library__alignments WHERE left_id=? AND left_revision=? UNION ALL SELECT left_id,left_revision,relation FROM mod_text_library__alignments WHERE right_id=? AND right_revision=? ORDER BY other';
        foreach(cms_query($db,$sql,[$id,$rev,$id,$rev]) as $row) {
            $other=mod_text_library__row($db,'section',(int)$row['other']);if(!$other||(int)$other['revision']!==(int)$row['wanted']) continue;
            $ed=mod_text_library__row($db,'edition',(int)$other['edition_id']);
            if(!$ed||(int)$ed['work_id']!==(int)$e['work_id']||(int)$ed['id']===(int)$e['id']||$ed['state']!=='published'||mod_text_library__visible_path($db,$other,$cache)===null) continue;
            yield [$other,$ed,$row['relation']];
        }
    })();$aligned=mod_text_library__page($others,$comparison,min($size,6));$out['readings']=[$reading];
    foreach($aligned['items'] as [$other,$ed,$relation]) if($r=mod_text_library__reading($db,$other,$ed,$relation,$cache)) $out['readings'][]=$r;
    $out['comparison']=$aligned['number'];$out['comparison_pages']=$aligned['pages'];return $out;
}
