<?php
// Internal companion of content.php; loaded by its existing entry.
// Root editors never obtain a reply merely by guessing its object ID.
function cms_content_object(PDO $db,string $id,bool $rootOnly=false): ?array {
    return cms_query($db,'SELECT * FROM core_material_document_rows WHERE entry_id=?'.($rootOnly?' AND thread_id IS NULL':''),[cms_content_id($id)])->fetch()?:null;
}
function cms_content_entry(PDO $db,string $id): ?array {return cms_content_object($db,$id,true);}
// Root material retrieval only; the owning operation establishes ACL separately.
function cms_content_entries_many(PDO $db,array $ids,bool $metadataOnly=false): array {
    $out=[];
    // Preserve root/document identity; metadata readers need no body.
    $columns=$metadataOnly?'e.entry_id,e.revision,e.title,e.summary,e.updated_at':'e.*,d.body';
    foreach(array_chunk(array_values(array_unique(array_map('cms_content_id',$ids))),400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,"SELECT $columns FROM core_content_entries e JOIN core_content_documents d ON d.subject=e.entry_id WHERE e.thread_id IS NULL AND e.entry_id IN ($in)",$batch) as $row)
            $out[$row['entry_id']]=$row;
    }
    return $out;
}
function cms_content_members_many(PDO $db,array $ids): array {
    $out=array_fill_keys(array_map('cms_content_id',$ids),[]);
    foreach(array_chunk(array_keys($out),800) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,"SELECT entry_id,set_key FROM core_content_members WHERE entry_id IN ($in) ORDER BY entry_id,set_key",$batch) as $row)
            $out[$row['entry_id']][]=$row['set_key'];
    }
    return $out;
}
function cms_content_members(PDO $db,string $id): array {
    return cms_content_members_many($db,[$id])[$id];
}
// Update the same membership relation without rewriting unchanged rows.
// The caller validates group identities and authority within this transaction.
function cms_content_write_members(PDO $db,string $id,array $sets,?array $old=null): bool {
    if (!$db->inTransaction()) throw new LogicException('Material transaction required.');
    $old??=cms_content_members($db,$id);
    $sets=array_values(array_unique($sets));
    if (!array_diff($old,$sets)&&!array_diff($sets,$old)) return false;
    foreach(array_chunk(array_values(array_diff($old,$sets)),799) as $batch)
        cms_query($db,'DELETE FROM core_content_members WHERE entry_id=? AND set_key IN ('.implode(',',array_fill(0,count($batch),'?')).')',[$id,...$batch]);
    cms_insert_batches($db,'INSERT INTO core_content_members(set_key,entry_id) VALUES',
        array_map(static fn($set)=>[$set,$id],array_values(array_diff($sets,$old))));
    return true;
}
// One definition and validation path for creating, editing and publishing.
function cms_content_active_fields(PDO $db,string $key): array {
    return array_filter(cms_content_fields($db,$key),static fn($f)=>!(int)$f['archived']);
}
function cms_content_validate_values(PDO $db,array $fields,$values,bool $published,string $id='',bool $complete=true): array {
    $normalized=cms_material_value_map($fields,$values,$published,$complete,'cms_content_field_value');
    $references=[];
    foreach($normalized as $key=>$value) {
        $f=$fields[$key];$kind=$f['field_type'];
        if (cms_content_choice_type($kind)) cms_content_choice_validate($f,$value);
        if (cms_content_reference_type($kind)) foreach(cms_content_reference_ids($kind,$value) as $related) {
            if ($related===$id) throw new DomainException('Invalid related object.');
            $references[$related][]=$f['target_type'];
        }
    }
    // All references still require a live root record and matching type.
    // Repeated targets across fields are checked in one indexed batch.
    foreach(array_chunk(array_keys($references),800) as $batch) {
        $found=[];
        foreach(cms_query($db,'SELECT entry_id,type_key FROM core_content_entries WHERE thread_id IS NULL AND entry_id IN ('.implode(',',array_fill(0,count($batch),'?')).')',$batch) as $target)
            $found[$target['entry_id']]=$target['type_key'];
        foreach($batch as $related) {
            if (!isset($found[$related])) throw new DomainException('Invalid related object.');
            foreach($references[$related] as $expected) if ($expected!==null&&$found[$related]!==$expected)
                throw new DomainException('Invalid related object.');
        }
    }
    return $normalized;
}
// Only anonymous-public targets may be copied into an author's publication.
// A private/assigned reader grant must not become a public publication grant.
function cms_content_author_check_targets(array $fields,array $values,callable $publicEntries,callable $publicFiles): void {
    $paths=$ids=[];
    foreach($values as $key=>$value) {
        $kind=$fields[$key]['field_type'];
        if (cms_content_reference_type($kind)) foreach(cms_content_reference_ids($kind,$value) as $id) $ids[$id]=true;
        if (cms_content_media_type($kind)) $paths[cms_media_reference_key($value)]=true;
    }
    if ($ids) {
        $visible=$publicEntries(array_keys($ids));
        foreach($ids as $id=>$_) if (empty($visible[$id])) throw new DomainException('Related object unavailable.');
    }
    if ($paths) {
        $marks=$publicFiles(array_keys($paths));
        foreach($paths as $path=>$_) if (($marks[$path]??false)!==true) throw new DomainException('Library file unavailable.');
    }
}
function cms_content_author_validate_values(PDO $db,array $fields,$input,bool $published): array {
    if (!$db->inTransaction()) throw new LogicException('Author validation requires the write transaction.');
    $values=cms_content_validate_values($db,$fields,$input,$published);
    require_once __DIR__.'/content-query.php';
    require_once dirname(__DIR__).'/storage/media-access.php';
    cms_content_author_check_targets($fields,$values,
        static fn($ids)=>cms_content_public_locations($db,$ids),
        static fn($paths)=>sps_media_reference_marks(DR,array_map(static fn($p)=>rawurldecode(substr($p,7)),$paths),$db));
    return $values;
}
function cms_content_scoped_fields(array $fields): array {
    return array_filter($fields,static fn($f)=>!(int)$f['archived']&&(int)$f['public']&&!cms_content_media_type($f['field_type'])&&!cms_content_reference_type($f['field_type']));
}
function cms_content_author_fields(array $fields,bool $reply=false): array {
    $out=[];
    foreach(cms_content_input_editable_fields($fields) as $key=>$f) {
        $mode=(int)$f[$reply?'reply_input':'author_input'];
        if (!$mode) continue;
        if ($reply) $f['required']=$mode===2?1:0;
        $out[$key]=$f;
    }
    return $out;
}
function cms_content_reply_fields(PDO $db,string $type): array {
    return cms_content_author_fields(cms_content_active_fields($db,$type),true);
}

// Preflight every selected revision in the same source scope before the first
// mutation. Membership reads are batched; finalization retains one CAS,
// immutable snapshot and event sequence per changed material.
function cms_content_group_selection_inside(PDO $db,string $type,string $source,array $selected,string $operation,string $group,int $groupRevision): void {
    if(!$db->inTransaction()||!in_array($operation,['add','remove'],true)||!$selected)
        throw new LogicException('Group selection transaction required.');
    $groups=cms_content_group_revisions($db,$source===''?[$group]:[$group,$source]);
    if(($groups[$group]??0)!==$groupRevision||($source!==''&&!isset($groups[$source])))
        throw new DomainException(cms_t('mt_stale'));
    $expected=[];
    foreach($selected as $id=>$rev) $expected[cms_content_id($id)]=cms_content_revision($rev,1);
    [$from,$args]=cms_content_from($db,['type'=>$type,'set'=>$source],false);
    foreach(array_chunk(array_keys($expected),400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));$found=[];
        foreach(cms_query($db,'SELECT e.entry_id,e.revision'.$from." AND e.entry_id IN ($in)",[...$args,...$batch]) as $row)
            $found[$row['entry_id']]=(int)$row['revision'];
        foreach($batch as $id) if(($found[$id]??0)!==$expected[$id])
            throw new DomainException(cms_t('editor_revision_changed'));
    }
    $members=cms_content_members_many($db,array_keys($expected));
    foreach($expected as $id=>$rev) {
        $old=$members[$id];$has=in_array($group,$old,true);
        if(($operation==='add'&&$has)||($operation==='remove'&&!$has)) continue;
        $next=$operation==='add'?[...$old,$group]:array_values(array_diff($old,[$group]));
        $wasPublic=cms_core_event_public_material($db,$id);
        if(cms_content_write_members($db,$id,$next,$old)) {
            cms_revision_record_write_inside($db,'material',['entry_id'=>$id,'type_key'=>$type],$rev,['updated_at'=>time()]);
            cms_content_finalize($db,$id,$wasPublic,syncMedia:false);
        }
    }
}
