<?php
// SPDX-License-Identifier: MIT
// Adapted from SkyBridge-Veda text-library cc59c286fe6e4f9f1720830b7035b7d0dfa03cb6.
require_once dirname(__DIR__,2).'/system/core/content-query.php';
require_once dirname(__DIR__,2).'/system/core/content-media.php';
require_once dirname(__DIR__,2).'/system/core/plain-text.php';
require_once dirname(__DIR__,2).'/system/core/query-page.php';
require_once dirname(__DIR__,2).'/system/core/content-import.php';
require_once __DIR__.'/search-index.php';
require_once dirname(__DIR__,2).'/system/core/operation-events.php';
function mod_text_library__integer($v,int $min=0): int {
    if ((!is_string($v)&&!is_int($v))||!preg_match('/^(?:0|[1-9][0-9]*)$/D',(string)$v)) throw new InvalidArgumentException('Invalid identifier.');
    $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min]]);
    if ($n===false) throw new InvalidArgumentException('Invalid identifier.');return $n;
}
function mod_text_library__collection($v): string {
    if (!is_string($v)||($v!==''&&!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$v))||strlen($v)>80) throw new InvalidArgumentException('Invalid collection key.');return $v;
}
function mod_text_library__enum($v,array $values): string {
    if (!in_array($v,$values,true)) throw new InvalidArgumentException('Invalid library kind.');return $v;
}
function mod_text_library__work_kinds(): array {return ['book','manuscript','article','multivolume','periodical','audio','dictionary','document'];}
function mod_text_library__edition_kinds(): array {return ['original','witness','facsimile','transcription','transliteration','translation','commentary','edition'];}
function mod_text_library__transaction(PDO $db): void {if(!$db->inTransaction()) throw new LogicException('Library snapshot required.');}
function mod_text_library__rows(PDO $db,string $kind,array $ids): array {
    $table=match($kind){'work'=>'works','edition'=>'editions','section'=>'sections'};
    $out=[];
    foreach(array_chunk(array_values(array_unique($ids)),400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,'SELECT * FROM mod_text_library__'.$table." WHERE id IN ($in)",$batch) as $row)
            $out[(int)$row['id']]=$row;
    }
    return $out;
}
function mod_text_library__row(PDO $db,string $kind,int $id): ?array {
    return mod_text_library__rows($db,$kind,[$id])[$id]??null;
}
function mod_text_library__source(PDO $db,?string $id,?int $revision): ?array {
    if ($id===null||$revision===null) return null;
    $r=cms_content_entry($db,$id);return $r&&(int)$r['revision']===$revision?$r:null;
}
function mod_text_library__source_input(PDO $db,array $p,bool $optional): array {
    $id=$p['entry_id']??'';if($optional&&$id==='') return [null,null];
    $id=cms_content_id($id);$rev=mod_text_library__integer($p['entry_revision']??null,1);
    if(!mod_text_library__source($db,$id,$rev)) throw new DomainException('Source revision unavailable.');return [$id,$rev];
}
// Current core public placement and exact material revision are mandatory.
function mod_text_library__source_key(array $row): string {
    return serialize([$row['entry_id'],$row['entry_revision']===null?null:(int)$row['entry_revision']]);
}
// Bounded batches use the same live anonymous ACL and exact source revision.
// No result or permission cache survives the owning operation.
function mod_text_library__public_sources(PDO $db,array $rows,bool $metadataOnly=false): array {
    $out=[];
    foreach(array_chunk($rows,128) as $batch) {
        $wanted=[];
        foreach($batch as $row)
            if(is_string($row['entry_id'])&&$row['entry_revision']!==null) $wanted[$row['entry_id']]=true;
        if(!$wanted) continue;
        $locations=cms_content_public_locations($db,array_keys($wanted),null,true);
        $blocks=[];
        foreach($locations as $location) if($location['block']!==null) $blocks[]=(int)$location['block'];
        $placements=cms_content_public_placements($db,$blocks,true);
        $entries=cms_content_entries_many($db,array_keys($locations),$metadataOnly);
        foreach($batch as $row) {
            $id=$row['entry_id'];$rev=$row['entry_revision'];
            if(!is_string($id)||$rev===null||!isset($locations[$id],$entries[$id])) continue;
            $location=$locations[$id];$entry=$entries[$id];
            if($location['block']!==null) {
                $placement=$placements[(int)$location['block']]??null;
                if(!$placement||!isset(cms_presentation_catalog()['collections'][$placement['config']['view']??''])) continue;
            }
            if((int)$entry['revision']!==(int)$rev) continue;
            $out[mod_text_library__source_key($row)]=['source'=>$entry,'location'=>$location];
        }
    }
    return $out;
}
function mod_text_library__public_source(PDO $db,array $r): ?array {
    return mod_text_library__public_sources($db,[$r])[mod_text_library__source_key($r)]??null;
}
function mod_text_library__batches(iterable $rows): iterable {
    $batch=[];
    try {
        foreach($rows as $row) {
            $batch[]=$row;
            if(count($batch)===128) {yield $batch;$batch=[];}
        }
        if($batch) yield $batch;
    } finally {if($rows instanceof PDOStatement) $rows->closeCursor();}
}
function mod_text_library__save_work(PDO $db,array $p): int {
    mod_text_library__transaction($db);$id=mod_text_library__integer($p['id']??0);$rev=mod_text_library__integer($p['revision']??0);
    [$entry,$entryRev]=mod_text_library__source_input($db,$p,false);
    $fields=[$entry,$entryRev,mod_text_library__enum($p['kind']??null,mod_text_library__work_kinds()),mod_text_library__collection($p['collection']??''),cms_plain_text($p['author']??'',4096,true),cms_plain_text($p['identifiers']??'',8192,true)];
    if($id===0&&$rev===0) {return cms_insert_id($db,'INSERT INTO mod_text_library__works(entry_id,entry_revision,kind,collection,author,identifiers) VALUES(?,?,?,?,?,?)',$fields);}
    if($id<1||$rev<1||cms_query($db,'UPDATE mod_text_library__works SET entry_revision=?,kind=?,collection=?,author=?,identifiers=?,revision=revision+1 WHERE id=? AND revision=? AND entry_id=?',[$entryRev,...array_slice($fields,2),$id,$rev,$entry])->rowCount()!==1) throw new DomainException('Work changed or unavailable.');
    mod_text_library__index_work($db,$id);
    if(cms_query($db,"SELECT 1 FROM mod_text_library__editions WHERE work_id=? AND state='published' LIMIT 1",[$id])->fetchColumn()!==false)
        cms_core_public_catalog_changed($db);
    return $id;
}
function mod_text_library__save_edition(PDO $db,array $p): int {
    mod_text_library__transaction($db);$id=mod_text_library__integer($p['id']??0);$rev=mod_text_library__integer($p['revision']??0);$work=mod_text_library__integer($p['work_id']??null,1);
    if(!mod_text_library__row($db,'work',$work)) throw new DomainException('Work unavailable.');
    $sup=mod_text_library__integer($p['supersedes']??0)?:null;
    if($sup!==null) {$old=mod_text_library__row($db,'edition',$sup);if(!$old||(int)$old['work_id']!==$work||$old['state']==='draft'||$sup===$id) throw new DomainException('Select a released predecessor of this work.');}
    $url=cms_plain_text($p['source_url']??'',2048,true);
    if($url!==''&&(!filter_var($url,FILTER_VALIDATE_URL)||!str_starts_with($url,'https://')||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null)) throw new InvalidArgumentException('Invalid source URL.');
    $fields=[$sup,cms_plain_text($p['title']??null,4096),cms_content_language_code($p['language']??null),mod_text_library__enum($p['kind']??null,mod_text_library__edition_kinds()),cms_plain_text($p['contributor']??'',4096,true),cms_plain_text($p['bibliography']??null,16384),cms_plain_text($p['date_note']??'',4096,true),$url,cms_plain_text($p['license']??'',4096,true),cms_plain_text($p['attribution']??'',8192,true),cms_plain_text($p['evidence']??'',32768,true)];
    if($id===0&&$rev===0) {return cms_insert_id($db,'INSERT INTO mod_text_library__editions(work_id,supersedes,title,language,kind,contributor,bibliography,date_note,source_url,license,attribution,evidence) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$work,...$fields]);}
    if($id<1||$rev<1||cms_query($db,"UPDATE mod_text_library__editions SET supersedes=?,title=?,language=?,kind=?,contributor=?,bibliography=?,date_note=?,source_url=?,license=?,attribution=?,evidence=?,revision=revision+1 WHERE id=? AND work_id=? AND revision=? AND state='draft'",[...$fields,$id,$work,$rev])->rowCount()!==1) throw new DomainException('Only the current draft edition can be edited.');return $id;
}
// UNION prevents infinite recursion even for corrupt cycles; no depth cap.
function mod_text_library__ancestors(PDO $db,int $edition,int $id): array {
    return cms_query($db,'WITH RECURSIVE a(id,parent_id) AS (SELECT id,parent_id FROM mod_text_library__sections WHERE edition_id=? AND id=? UNION SELECT s.id,s.parent_id FROM mod_text_library__sections s JOIN a ON s.id=a.parent_id WHERE s.edition_id=?) SELECT s.* FROM a JOIN mod_text_library__sections s USING(id)',[$edition,$id,$edition])->fetchAll();
}
function mod_text_library__parent(PDO $db,int $edition,int $id,?int $parent): void {
    if($parent===null) return;$r=mod_text_library__ancestors($db,$edition,$parent);
    if(!$r||in_array($id,array_map('intval',array_column($r,'id')),true)||!in_array(null,array_column($r,'parent_id'),true)) throw new DomainException('Invalid or cyclic section parent.');
}
// File pins are common file-version receipts, not duplicated payloads.
function mod_text_library__file_pins(PDO $db,array $source,bool $strict=true): array {
    $refs=cms_content_media_paths($source['body'],DR)+cms_content_media_fields($db,$source['type_key'],$source['entry_id'],true);
    $addresses=[];foreach(array_keys($refs) as $path) $addresses[]=cms_file_url_relative($path,'/files/','media-public');
    $rows=cms_media_records_by_addresses($db,$addresses);$out=[];
    foreach($addresses as $address) {if(!isset($rows[$address])) {if($strict) throw new DomainException('Referenced file unavailable.');continue;}$r=$rows[$address];$out[]=['address'=>$address,'version'=>(int)$r['head_version'],'sha256'=>$r['sha256']];}
    return $out;
}
function mod_text_library__save_section(PDO $db,array $p): int {
    mod_text_library__transaction($db);$id=mod_text_library__integer($p['id']??0);$rev=mod_text_library__integer($p['revision']??0);$edition=mod_text_library__integer($p['edition_id']??null,1);$ev=mod_text_library__integer($p['edition_revision']??null,1);
    $parent=mod_text_library__integer($p['parent_id']??0)?:null;mod_text_library__parent($db,$edition,$id,$parent);
    [$entry,$entryRev]=mod_text_library__source_input($db,$p,true);$files=$entry===null?[]:mod_text_library__file_pins($db,mod_text_library__source($db,$entry,$entryRev));
    $fields=[$parent,mod_text_library__integer($p['position']??null,1),cms_plain_text($p['reference']??null,256),cms_plain_text($p['label']??null,4096),$entry,$entryRev,json_encode($files,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)];
    if(cms_query($db,"UPDATE mod_text_library__editions SET revision=revision+1 WHERE id=? AND revision=? AND state='draft'",[$edition,$ev])->rowCount()!==1) throw new DomainException('Edition changed.');
    if($id===0&&$rev===0) {return cms_insert_id($db,'INSERT INTO mod_text_library__sections(edition_id,parent_id,position,reference,label,entry_id,entry_revision,files_json) VALUES(?,?,?,?,?,?,?,?)',[$edition,...$fields]);}
    if($id<1||$rev<1||cms_query($db,'UPDATE mod_text_library__sections SET parent_id=?,position=?,reference=?,label=?,entry_id=?,entry_revision=?,files_json=?,revision=revision+1 WHERE id=? AND edition_id=? AND revision=?',[...$fields,$id,$edition,$rev])->rowCount()!==1) throw new DomainException('Section changed.');return $id;
}
function mod_text_library__files(PDO $db,array $section,array $source): array {
    $pins=json_decode($section['files_json'],true,32,JSON_THROW_ON_ERROR);
    $current=array_column(mod_text_library__file_pins($db,$source,false),null,'address');
    $access=sps_media_access_records(DR,array_column($pins,'address'),false,$db,true);$out=[];
    foreach($pins as $p) {
        $address=$p['address'];$r=$access[$address]['record']??null;
        if(!$r||($current[$address]??null)!==$p) continue;
        $out[]=['url'=>cms_media_url($address).'?'.http_build_query(['file_version'=>$p['version'],'file_sha256'=>$p['sha256']]),'name'=>$r['name'],'mime'=>$r['mime'],'version'=>$p['version'],'sha256'=>$p['sha256'],'bytes'=>(int)$r['bytes']];
    }
    return ['files'=>$out,'unavailable_files'=>count($pins)-count($out)];
}
// Owner administration only: resolve the exact historical file pin even
// after replacement, without republishing it or changing the public reader.
function mod_text_library__owner_files(PDO $db,array $section): array {
    mod_text_library__transaction($db);
    $out=[];
    foreach(json_decode($section['files_json'],true,32,JSON_THROW_ON_ERROR) as $p) {
        $row=cms_media_record_version($db,$p['address'],$p['version'],$p['sha256']);
        $out[]=['name'=>$row['name']??$p['address'],'version'=>$p['version'],
            'historical'=>$row!==null&&(int)$row['head_version']!==$p['version'],
            'url'=>$row?'media-preview.php?'.http_build_query(['path'=>cms_media_url($p['address']),'file_version'=>$p['version'],'file_sha256'=>$p['sha256']],'','&',PHP_QUERY_RFC3986):null];
    }
    return $out;
}
// Import a hierarchy of existing, revision-bound CMS materials. The manifest
// uses local keys only; the transaction resolves them to new stable section IDs.
// A malformed or cyclic manifest cannot partially import an edition.
function mod_text_library__import_sections(PDO $db,int $edition,int $revision,string $json): array {
    mod_text_library__transaction($db);$e=mod_text_library__row($db,'edition',$edition);
    if(!$e||$e['state']!=='draft'||(int)$e['revision']!==$revision) throw new DomainException('Edition changed.');
    $rows=json_decode($json,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($rows)||!array_is_list($rows)||!$rows) throw new InvalidArgumentException('Expected a nonempty section manifest.');
    $pending=[];$children=[];$refs=[];
    foreach($rows as $row) {
        if(!is_array($row)||array_diff(array_keys($row),['key','parent','position','reference','label','entry_id','entry_revision','material'])) throw new InvalidArgumentException('Unknown section field.');
        if(array_key_exists('material',$row)&&(!is_array($row['material'])||array_key_exists('entry_id',$row)||array_key_exists('entry_revision',$row))) throw new InvalidArgumentException('Choose an existing material or a new draft, not both.');
        $key=$row['key']??null;$parent=$row['parent']??'';
        if(!is_string($key)||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,127}$/D',$key)||isset($pending[$key])||!is_string($parent)||($parent!==''&&!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,127}$/D',$parent))) throw new InvalidArgumentException('Invalid local section key.');
        $ref=cms_plain_text($row['reference']??null,256);
        if(isset($refs[$ref])) throw new InvalidArgumentException('Duplicate edition locator.');
        $refs[$ref]=true;$row['reference']=$ref;$pending[$key]=$row;$children[$parent][]=$key;
    }
    foreach($children as $parent=>$keys) if((string)$parent!==''&&!isset($pending[$parent])) throw new InvalidArgumentException('Unknown section parent.');
    $queue=$children['']??[];$ids=[];
    for($i=0;$i<count($queue);++$i) {
        $key=$queue[$i];$row=$pending[$key];$parent=$row['parent']??'';
        if(array_key_exists('material',$row)) {
            // Trusted shared importer validates paragraphs, fields, type and
            // creates a canonical draft with an immutable receipt; no publish.
            $material=$row['material'];
            $identity=hash('sha256','edition:'.$edition.':'.$row['reference']);
            $evidence=hash('sha256',json_encode($material,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
            $receipt=cms_content_import_draft($db,'text-library',$identity,$evidence,$material);
            if(!$receipt['created']) throw new DomainException('Section material already imported; review its receipt.');
            $entry=cms_content_entry($db,$receipt['entry_id']);
            if(!$entry||$entry['state']!=='draft') throw new DomainException('Imported draft unavailable.');
            $row['entry_id']=$receipt['entry_id'];$row['entry_revision']=(int)$entry['revision'];
        }
        $ids[$key]=mod_text_library__save_section($db,['edition_id'=>$edition,'edition_revision'=>$revision++,'parent_id'=>$parent===''?0:$ids[$parent]]+array_intersect_key($row,array_flip(['position','reference','label','entry_id','entry_revision'])));
        foreach($children[$key]??[] as $child) $queue[]=$child;
    }
    if(count($ids)!==count($pending)) throw new DomainException('Cyclic section hierarchy.');
    return $ids;
}
function mod_text_library__publish(PDO $db,int $id,int $revision,$confirmed): void {
    mod_text_library__transaction($db);$e=mod_text_library__row($db,'edition',$id);
    if($confirmed!=='1'||!$e||$e['state']!=='draft'||(int)$e['revision']!==$revision||$e['license']===''||$e['attribution']===''||$e['evidence']===''||!mod_text_library__public_source($db,mod_text_library__row($db,'work',(int)$e['work_id']))) throw new DomainException('Review rights and source before publishing.');
    $usable=false;
    foreach(cms_query($db,'SELECT * FROM mod_text_library__sections WHERE edition_id=? ORDER BY id',[$id]) as $s) {
        if($s['entry_id']===null) {if($s['entry_revision']!==null) throw new DomainException('Source removed.');continue;}
        $source=mod_text_library__public_source($db,$s);if(!$source) throw new DomainException('Section source unavailable or changed.');
        $files=mod_text_library__files($db,$s,$source['source']);if($files['unavailable_files']) throw new DomainException('File version unavailable.');
        if($files['files']||cms_html_plain_text($source['source']['body'])!=='') $usable=true;
    }
    if(!$usable) throw new DomainException('No readable text or file evidence.');
    if(cms_query($db,"UPDATE mod_text_library__editions SET state='published',reviewed_at=?,revision=revision+1 WHERE id=? AND revision=? AND state='draft'",[time(),$id,$revision])->rowCount()!==1) throw new DomainException('Edition changed.');
    mod_text_library__index_edition($db,$id,$revision+1);
    cms_core_public_catalog_changed($db);
}
function mod_text_library__withdraw(PDO $db,int $id,int $revision,$confirmed): void {
    mod_text_library__transaction($db);if($confirmed!=='1'||cms_query($db,"UPDATE mod_text_library__editions SET state='withdrawn',revision=revision+1 WHERE id=? AND revision=? AND state='published'",[$id,$revision])->rowCount()!==1) throw new DomainException('Edition changed or withdrawal not confirmed.');
    mod_text_library__index_clear($db,$id);
    cms_core_public_catalog_changed($db);
}
function mod_text_library__align(PDO $db,int $a,int $b,int $ar,int $br,string $relation): void {
    mod_text_library__transaction($db);$relation=mod_text_library__enum($relation,['exact','partial','uncertain']);$left=mod_text_library__row($db,'section',$a);$right=mod_text_library__row($db,'section',$b);
    if(!$left||!$right||(int)$left['revision']!==$ar||(int)$right['revision']!==$br||$left['edition_id']===$right['edition_id']) throw new DomainException('Invalid alignment target or revision.');
    $le=mod_text_library__row($db,'edition',(int)$left['edition_id']);$re=mod_text_library__row($db,'edition',(int)$right['edition_id']);
    if($le['work_id']!==$re['work_id']||$le['state']!=='published'||$re['state']!=='published') throw new DomainException('Align released sections of one work.');
    if($a>$b) {[$a,$b]=[$b,$a];[$ar,$br]=[$br,$ar];}
    cms_query($db,'INSERT INTO mod_text_library__alignments(left_id,right_id,relation,left_revision,right_revision) VALUES(?,?,?,?,?) ON CONFLICT(left_id,right_id) DO UPDATE SET relation=excluded.relation,left_revision=excluded.left_revision,right_revision=excluded.right_revision',[$a,$b,$relation,$ar,$br]);
}
