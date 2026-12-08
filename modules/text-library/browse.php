<?php
require_once __DIR__.'/model.php';
require_once dirname(__DIR__,2).'/system/core/output-format.php';
require_once dirname(__DIR__,2).'/system/core/search-text.php';
// One snapshot, no copied document or authorization cache across requests.
function mod_text_library__work_projection(array $w,array $source): array {
    return ['id'=>(int)$w['id'],'kind'=>$w['kind'],'title'=>$source['source']['title'],'description'=>cms_html_plain_text($source['source']['summary']),'collection'=>$w['collection'],'author'=>$w['author'],'identifiers'=>$w['identifiers']];
}
function mod_text_library__work_models(PDO $db,array $works): array {
    $out=[];
    foreach(array_chunk($works,128) as $batch) {
        $ids=array_map('intval',array_column($batch,'id'));
        if(!$ids) continue;
        $in=implode(',',array_fill(0,count($ids),'?'));
        $published=array_fill_keys(cms_query($db,"SELECT DISTINCT work_id FROM mod_text_library__editions WHERE state='published' AND work_id IN ($in)",$ids)->fetchAll(PDO::FETCH_COLUMN),true);
        $eligible=array_values(array_filter($batch,static fn($w)=>isset($published[(int)$w['id']])));
        $sources=mod_text_library__public_sources($db,$eligible,true);
        foreach($eligible as $w) {
            $source=$sources[mod_text_library__source_key($w)]??null;
            if($source!==null) $out[(int)$w['id']]=mod_text_library__work_projection($w,$source);
        }
    }
    return $out;
}
// The catalogue and discovery use the same published-existence predicate.
// Filter before hydration and never read a work body for metadata only.
function mod_text_library__work_batches(PDO $db,string $collection,bool $catalog): iterable {
    mod_text_library__transaction($db);
    $published=" FROM mod_text_library__editions e WHERE e.work_id=w.id AND e.state='published'";
    $sql='SELECT w.*'.($catalog?'':",(SELECT max(e.reviewed_at)$published) AS latest_reviewed_at").' FROM mod_text_library__works w';
    if($catalog) $sql.=' JOIN core_content_entries e ON e.entry_id=w.entry_id';
    $sql.=" WHERE EXISTS(SELECT 1$published)".($collection===''?'':' AND w.collection=?').($catalog?' ORDER BY e.title,w.id':' ORDER BY w.id');
    foreach(mod_text_library__batches(cms_query($db,$sql,$collection===''?[]:[$collection])) as $batch) {
        $sources=mod_text_library__public_sources($db,$batch,true);$visible=[];
        foreach($batch as $w) {
            $source=$sources[mod_text_library__source_key($w)]??null;
            if($source!==null) $visible[(int)$w['id']]=['work'=>$w,'source'=>$source];
        }
        if($visible) yield $visible;
    }
}
function mod_text_library__work_model(PDO $db,array $w): ?array {
    return mod_text_library__work_models($db,[$w])[(int)$w['id']]??null;
}
function mod_text_library__edition_model(array $e): array {
    return ['id'=>(int)$e['id'],'work_id'=>(int)$e['work_id'],'title'=>$e['title'],'kind'=>$e['kind'],'language'=>$e['language'],'contributor'=>$e['contributor'],'bibliography'=>$e['bibliography'],'date_note'=>$e['date_note'],'source_url'=>$e['source_url'],'license'=>$e['license'],'attribution'=>$e['attribution'],'revision'=>(int)$e['revision'],'supersedes'=>(int)($e['supersedes']??0)];
}
function mod_text_library__section_model(array $s): array {
    return ['id'=>(int)$s['id'],'edition_id'=>(int)$s['edition_id'],'parent_id'=>(int)($s['parent_id']??0),'position'=>(int)$s['position'],'reference'=>$s['reference'],'label'=>$s['label'],'revision'=>(int)$s['revision']];
}
// Read the union of ancestor chains. UNION terminates for corrupt cycles;
// the independent parent traversal still rejects cycles and foreign editions.
// The cache contains booleans only and belongs to this transaction's caller.
function mod_text_library__visibility_batch(PDO $db,array $sections,array &$cache,bool $includeSources=false): array {
    if(!$sections) return ['paths'=>[],'sources'=>[]];
    if(count($sections)>128) throw new InvalidArgumentException('Library visibility batch too large.');
    $ids=array_map('intval',array_column($sections,'id'));
    $targets=array_fill_keys($ids,true);
    $in=implode(',',array_fill(0,count($ids),'?'));
    $sql="WITH RECURSIVE a(id,edition_id,parent_id) AS (
        SELECT id,edition_id,parent_id FROM mod_text_library__sections WHERE id IN ($in)
        UNION SELECT s.id,s.edition_id,s.parent_id FROM mod_text_library__sections s JOIN a ON s.id=a.parent_id AND s.edition_id=a.edition_id
    ) SELECT s.* FROM a JOIN mod_text_library__sections s USING(id)";
    $by=array_column(cms_query($db,$sql,$ids)->fetchAll(),null,'id');
    $needed=[];$full=[];
    foreach($by as $r) {
        if($r['entry_id']===null&&$r['entry_revision']===null) continue;
        $key=mod_text_library__source_key($r);
        if($includeSources&&isset($targets[(int)$r['id']])) $full[$key]=$r;
        elseif(!array_key_exists($key,$cache)) $needed[$key]=$r;
    }
    $needed=array_diff_key($needed,$full);
    $metadata=mod_text_library__public_sources($db,array_values($needed),true);
    $sources=mod_text_library__public_sources($db,array_values($full));
    foreach($needed as $key=>$r) $cache[$key]=isset($metadata[$key]);
    foreach($full as $key=>$r) $cache[$key]=isset($sources[$key]);
    $paths=[];
    foreach($sections as $s) {
        $id=(int)$s['id'];$edition=(int)$s['edition_id'];$path=[];$seen=[];
        while($id!==0) {
            if(!isset($by[$id])||isset($seen[$id])||(int)$by[$id]['edition_id']!==$edition) continue 2;
            $seen[$id]=true;$r=$by[$id];
            if(($r['entry_id']!==null||$r['entry_revision']!==null)&&!($cache[mod_text_library__source_key($r)]??false)) continue 2;
            $path[]=mod_text_library__section_model($r);$id=(int)($r['parent_id']??0);
        }
        $paths[(int)$s['id']]=array_reverse($path);
    }
    return ['paths'=>$paths,'sources'=>$sources];
}
function mod_text_library__visible_path(PDO $db,array $s,array &$cache): ?array {
    return mod_text_library__visibility_batch($db,[$s],$cache)['paths'][(int)$s['id']]??null;
}
function mod_text_library__reading(PDO $db,array $s,array $e,string $relation,array &$cache): ?array {
    if($e['state']!=='published'||(int)$s['edition_id']!==(int)$e['id']) return null;
    $visible=mod_text_library__visibility_batch($db,[$s],$cache,true);
    if(!isset($visible['paths'][(int)$s['id']])) return null;
    $source=$s['entry_id']===null?null:($visible['sources'][mod_text_library__source_key($s)]??null);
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
        // Indexed candidates are never trusted for visibility or snippets.
        // Exact matching and all ACL checks still run in this read snapshot.
        $rows=(static function()use($db,$collection,$work,$edition,$terms,&$cache): iterable {
            foreach(mod_text_library__batches(mod_text_library__index_candidates($db,$collection,$work,$edition,$terms)) as $batch) {
                $works=mod_text_library__rows($db,'work',array_column($batch,'work_id'));
                $models=mod_text_library__work_models($db,array_values($works));
                $editions=mod_text_library__rows($db,'edition',array_column($batch,'edition_id'));
                $visible=mod_text_library__visibility_batch($db,$batch,$cache,true);
                foreach($batch as $row) {
                    $wid=(int)$row['work_id'];$eid=(int)$row['edition_id'];
                    if(!isset($models[$wid],$works[$wid],$editions[$eid],$visible['paths'][(int)$row['id']])) continue;
                    $wm=$models[$wid];$src=$visible['sources'][mod_text_library__source_key($row)]??null;
                    $text=mod_text_library__index_text($row,$works[$wid],$editions[$eid],$src['source']??null,['title'=>$wm['title']]);
                    $fold=sps_search_fold($text);
                    foreach($terms as $term) if(!str_contains($fold,$term)) continue 2;
                    yield ['work_id'=>$wid,'work_title'=>$wm['title'],'section'=>mod_text_library__section_model($row),'excerpt'=>sps_search_excerpt_folded($text,$fold,$terms)];
                }
            }
        })();$page=mod_text_library__page($rows,$number,$size);
        return array_replace($blank,['mode'=>'search','hits'=>$page['items'],'number'=>$page['number'],'pages'=>$page['pages']]);
    }
    if(!$work) {
        $rows=(static function()use($db,$collection): iterable {
            foreach(mod_text_library__work_batches($db,$collection,true) as $batch)
                foreach($batch as $row) yield mod_text_library__work_projection($row['work'],$row['source']);
        })();$page=mod_text_library__page($rows,$number,$size);
        return array_replace($blank,['mode'=>'catalog','works'=>$page['items'],'number'=>$page['number'],'pages'=>$page['pages']]);
    }
    if(!$edition) {
        $from=" FROM mod_text_library__editions WHERE work_id=? AND state='published'";
        $page=cms_query_page($db,'SELECT count(*)'.$from,'SELECT *'.$from.' ORDER BY id LIMIT ? OFFSET ?',[$work],$number,$size);
        return array_replace($blank,['mode'=>'editions','editions'=>array_map('mod_text_library__edition_model',$page['items']),'number'=>$page['number'],'pages'=>$page['pages']]);
    }
    $rows=(static function()use($db,$edition,$section,&$cache): iterable {
        $rows=cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id=? AND parent_id IS ? ORDER BY position,id',[$edition,$section?:null]);
        foreach(mod_text_library__batches($rows) as $batch) {
            $visible=mod_text_library__visibility_batch($db,$batch,$cache)['paths'];
            foreach($batch as $r) if(isset($visible[(int)$r['id']])) yield mod_text_library__section_model($r);
        }
    })();$page=mod_text_library__page($rows,$number,$size);
    $out=array_replace($blank,['mode'=>$section?'reader':'sections','sections'=>$page['items'],'number'=>$page['number'],'pages'=>$page['pages']]);
    if(!$section) return $out;
    $reading=mod_text_library__reading($db,$s,$e,'selected',$cache);if($reading===null) return $blank;
    // Explicit, many-to-many, revision-bound alignments. Matching labels alone
    // never imply textual equivalence, and hidden editions never enter counts.
    $others=(static function()use($db,$s,$e,&$cache): iterable {
        $id=(int)$s['id'];$rev=(int)$s['revision'];
        $sql='SELECT right_id AS other,right_revision AS wanted,relation FROM mod_text_library__alignments WHERE left_id=? AND left_revision=? UNION ALL SELECT left_id,left_revision,relation FROM mod_text_library__alignments WHERE right_id=? AND right_revision=? ORDER BY other';
        foreach(mod_text_library__batches(cms_query($db,$sql,[$id,$rev,$id,$rev])) as $batch) {
            $sections=mod_text_library__rows($db,'section',array_column($batch,'other'));
            $editions=mod_text_library__rows($db,'edition',array_column($sections,'edition_id'));
            $eligible=[];
            foreach($batch as $row) {
                $other=$sections[(int)$row['other']]??null;
                if(!$other||(int)$other['revision']!==(int)$row['wanted']) continue;
                $ed=$editions[(int)$other['edition_id']]??null;
                if(!$ed||(int)$ed['work_id']!==(int)$e['work_id']||(int)$ed['id']===(int)$e['id']||$ed['state']!=='published') continue;
                $eligible[]=[$other,$ed,$row['relation']];
            }
            $visible=mod_text_library__visibility_batch($db,array_column($eligible,0),$cache)['paths'];
            foreach($eligible as $item) if(isset($visible[(int)$item[0]['id']])) yield $item;
        }
    })();$aligned=mod_text_library__page($others,$comparison,min($size,6));$out['readings']=[$reading];
    foreach($aligned['items'] as [$other,$ed,$relation]) if($r=mod_text_library__reading($db,$other,$ed,$relation,$cache)) $out['readings'][]=$r;
    $out['comparison']=$aligned['number'];$out['comparison_pages']=$aligned['pages'];return $out;
}


// One anonymous projection for the common discovery service. No URL, file
// path, private note, research data or rights evidence leaves this provider.
// Reuse the reader's exact source/revision and ancestor visibility predicates.
function mod_text_library__discovery_rows(PDO $db,array $block,string $kind): iterable {
    mod_text_library__transaction($db);
    $collection=mod_text_library__collection($block['config']['collection']??'');
    $kinds=['text-library.work','text-library.edition','text-library.section'];
    if($kind!=='all'&&!in_array($kind,$kinds,true)) return;
    $want=static fn(string $type): bool=>$kind==='all'||$kind===$type;
    $sections=$want('text-library.section');$editions=$want('text-library.edition');
    foreach(mod_text_library__work_batches($db,$collection,false) as $works) {
        $workItem=static function(int $id,array $row): array {
            $w=$row['work'];$source=$row['source']['source'];
            return ['kind'=>'text-library.work','title'=>$source['title'],
                'modified'=>max((int)$source['updated_at'],(int)$w['latest_reviewed_at']),'params'=>['tlw'=>$id]];
        };
        // Work-only discovery never enumerates editions or sections.
        if(!$sections&&!$editions) {
            foreach($works as $id=>$row) yield $workItem($id,$row);
            continue;
        }
        $ids=array_keys($works);$in=implode(',',array_fill(0,count($ids),'?'));
        $fields=$sections?'s.id AS section_id,s.label AS section_label':'NULL AS section_id,NULL AS section_label';
        $join=$sections?' LEFT JOIN mod_text_library__sections s ON s.edition_id=e.id':'';
        $sql="SELECT e.work_id,e.id AS edition_id,e.title AS edition_title,e.reviewed_at,$fields FROM mod_text_library__editions e$join
            WHERE e.work_id IN ($in) AND e.state='published' ORDER BY e.work_id,e.id".($sections?',s.id':'');
        $previousWork=null;$previousEdition=null;$cache=[];
        foreach(mod_text_library__batches(cms_query($db,$sql,$ids)) as $batch) {
            $targets=[];
            foreach($batch as $row) if($row['section_id']!==null)
                $targets[]=['id'=>(int)$row['section_id'],'edition_id'=>(int)$row['edition_id']];
            $visible=mod_text_library__visibility_batch($db,$targets,$cache)['paths'];
            foreach($batch as $row) {
                $wid=(int)$row['work_id'];$eid=(int)$row['edition_id'];$source=$works[$wid]['source']['source'];
                $stamp=max((int)$source['updated_at'],(int)$row['reviewed_at']);
                if($previousWork!==$wid&&$want('text-library.work')) yield $workItem($wid,$works[$wid]);
                if($previousEdition!==$eid&&$editions)
                    yield ['kind'=>'text-library.edition','title'=>$row['edition_title'],'modified'=>$stamp,'params'=>['tlw'=>$wid,'tle'=>$eid]];
                $previousWork=$wid;$previousEdition=$eid;
                if($sections&&$row['section_id']!==null&&isset($visible[(int)$row['section_id']]))
                    yield ['kind'=>'text-library.section','title'=>$row['edition_title'].' · '.$row['section_label'],'modified'=>$stamp,
                        'params'=>['tlw'=>$wid,'tle'=>$eid,'tls'=>(int)$row['section_id']]];
            }
        }
    }
}


// Reuse the already authorized browse model. Never canonicalize private
// research, search results, pagination or an unavailable resource.
function mod_text_library__public_identity(array $model): ?array {
    if(($model['q']??'')!==''||!in_array($model['mode']??null,['editions','sections','reader'],true)||
        !is_array($model['work']??null)) return null;
    $w=$model['work'];$params=['tlw'=>(int)$w['id']];
    $kind='text-library.work';$title=$w['title'];
    if(is_array($e=$model['edition']??null)) {
        $params['tle']=(int)$e['id'];$kind='text-library.edition';$title=$e['title'];
        if(is_array($s=$model['section']??null)) {
            $params['tls']=(int)$s['id'];$kind='text-library.section';$title=$e['title'].' · '.$s['label'];
        }
    }
    return ['kind'=>$kind,'title'=>$title,'params'=>$params,'modified'=>0];
}
