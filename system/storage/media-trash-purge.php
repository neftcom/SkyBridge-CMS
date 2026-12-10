<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/media-trash.php';

// Permanent removal is deliberately separate from reversible trash movement.
// These readers use existing storage identities, not filesystem filenames.
function cms_media_trash_purge_add(int $a,int $b): int {
    if ($a<0||$b<0||$a>PHP_INT_MAX-$b) throw new DomainException('Media inventory amount overflow.');
    return $a+$b;
}
function cms_media_trash_purge_hash($hash,array $row): void {
    hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n");
}
function cms_media_trash_purge_inventory_inside(PDO $db,int $actor,array $selection): array {
    cms_file_record_transaction($db);
    if ($actor<1||!cms_access_owner($db,$actor)||!cms_access_current($db,$actor))
        throw new DomainException('Media purge review denied.');
    $all=$selection===['all'];$wanted=$all?[]:cms_media_trash_selection($selection);
    $roots=[];foreach(cms_media_trash_entries_inside($db)['entries'] as $entry) {
        $id=$entry['id'];if (!$all&&!isset($wanted[$id])) continue;
        $token=cms_media_trash_token($entry);
        if (!$all&&!hash_equals($token,$wanted[$id])) throw new DomainException('Trash selection changed; review again.');
        $roots[$id]=$entry;
    }
    if (!$all&&count($roots)!==count($wanted)) throw new DomainException('Trash selection changed; review again.');
    ksort($roots,SORT_STRING);
    $hash=hash_init('sha256');cms_media_trash_purge_hash($hash,['cms.media.trash.purge.v1',$actor,$all,array_values($roots)]);
    $rows=cms_query($db,'SELECT node_id,parent_id,name,kind,deleted_at,revision,head_version FROM core_workspace_nodes WHERE workspace_id=? ORDER BY node_id',[CMS_MEDIA_WORKSPACE]);
    $selected=[];$nodes=[];$heads=[];$addresses=[];$protected=0;
    foreach(cms_file_tree_from_rows($rows,null,false,true) as $row) {
        $id=$row['node_id'];
        if (!isset($roots[$id])&&!isset($selected[$row['parent_id']??''])) continue;
        $selected[$id]=true;$nodes[]=$id;$path=$row['tree_path'];
        $kind=$row['kind'];
        cms_media_trash_purge_hash($hash,[$id,$row['parent_id'],$row['name'],$kind,$row['deleted_at']===null?null:(int)$row['deleted_at'],
            (int)$row['revision'],$row['head_version']===null?null:(int)$row['head_version']]);
        if ($kind==='folder'&&(in_array($path,['editor/page','editor/jobs','editor/scientific','editor/events'],true)||
            (!str_contains($path,'/')&&cms_media_record_controlled_root($path)))) ++$protected;
        if ($kind==='file') {
            $head=(int)$row['head_version'];if ($head<1) throw new DomainException('Missing file head.');
            $heads[$id]=$head;
            $address=cms_media_record_address($row+['workspace_id'=>CMS_MEDIA_WORKSPACE]);
            $addresses[$address]=true;$addresses[$path]=true; // also protect reviewed legacy paths
        }
    }
    $ordered=array_keys($heads);sort($ordered,SORT_STRING);
    $payloads=[];$versions=0;$logical=0;$seen=[];
    foreach(array_chunk($ordered,400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,"SELECT node_id,version,mime,bytes,sha256,actor_id,created_at FROM core_workspace_versions
            WHERE workspace_id=? AND node_id IN ($in) ORDER BY node_id,version",[CMS_MEDIA_WORKSPACE,...$batch]) as $v) {
            $id=$v['node_id'];$version=(int)$v['version'];$bytes=(int)$v['bytes'];$digest=$v['sha256'];
            if (!isset($heads[$id])||$version<1||$version>$heads[$id]||$bytes<0||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))
                throw new DomainException('Invalid retained file version.');
            if ($version===$heads[$id]) $seen[$id]=true;
            $p=$payloads[$digest]??['bytes'=>$bytes,'selected'=>0];
            if ($p['bytes']!==$bytes) throw new DomainException('Inconsistent payload size.');
            $p['selected']=cms_media_trash_purge_add($p['selected'],1);$payloads[$digest]=$p;
            $versions=cms_media_trash_purge_add($versions,1);$logical=cms_media_trash_purge_add($logical,$bytes);
            cms_media_trash_purge_hash($hash,[$id,$version,$v['mime'],$bytes,$digest,(int)$v['actor_id'],(int)$v['created_at']]);
        }
    }
    if (count($seen)!==count($heads)) throw new DomainException('Missing retained file head.');
    ksort($payloads,SORT_STRING);$unique=0;$releasable=0;$released=0;$shared=0;$verify=[];$found=[];
    foreach(array_chunk(array_keys($payloads),400) as $batch) {
        $in=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,"SELECT p.sha256,p.bytes,count(v.sha256) AS refs FROM core_file_payloads p
            LEFT JOIN core_workspace_versions v ON v.sha256=p.sha256 WHERE p.sha256 IN ($in)
            GROUP BY p.sha256,p.bytes ORDER BY p.sha256",$batch) as $row) {
            $digest=$row['sha256'];$p=$payloads[$digest]??null;$bytes=(int)$row['bytes'];$refs=(int)$row['refs'];
            if (!$p||isset($found[$digest])||$bytes!==$p['bytes']||$refs<$p['selected']) throw new DomainException('Payload inventory changed.');
            $found[$digest]=true;$verify[$digest]=$bytes;$unique=cms_media_trash_purge_add($unique,$bytes);
            if ($refs===$p['selected']) {$releasable=cms_media_trash_purge_add($releasable,$bytes);++$released;}
            else ++$shared;
            cms_media_trash_purge_hash($hash,[$digest,$bytes,$p['selected'],$refs]);
        }
    }
    if (count($found)!==count($payloads)) throw new DomainException('Missing retained payload.');
    $addresses=array_map('strval',array_keys($addresses));sort($addresses,SORT_STRING);
    return ['inventory_sha256'=>hash_final($hash),'roots'=>array_values($roots),'nodes'=>array_reverse($nodes),
        'addresses'=>$addresses,'verify'=>$verify,'protected'=>$protected,'counts'=>[
            'roots'=>count($roots),'nodes'=>count($nodes),'files'=>count($heads),'versions'=>$versions,
            'logical_bytes'=>$logical,'unique_payloads'=>count($payloads),'unique_bytes'=>$unique,
            'shared_payloads'=>$shared,'releasable_payloads'=>$released,'releasable_bytes'=>$releasable]];
}
// The common reference scanner already includes current and historical
// editorial records, drafts, module records and reviewed deployed sources.
// Additionally protect active local PDF jobs and durable import source URLs.
function cms_media_trash_purge_dependencies(PDO $db,string $site,array $addresses): array {
    $scan=sps_usage_references_snapshot($site,$addresses,false,$db);
    $linked=0;foreach($scan['references'] as $sources) if ($sources) ++$linked;
    $wanted=array_fill_keys($addresses,true);$jobs=0;$imports=0;
    if ($addresses) {
        foreach(cms_query($db,"SELECT input_json FROM core_scheduled_operations
            WHERE operation IN ('document.pdf.inspect','document.pdf.prepare') AND state IN ('queued','leased')") as $row) {
            $input=json_decode($row['input_json'],true,16,JSON_THROW_ON_ERROR);
            $address=$input['source']['address']??null;
            if (!is_string($address)||cms_media_record_id_from_address($address)===null)
                throw new DomainException('Active document job source unavailable.');
            if (isset($wanted[$address])) ++$jobs;
        }
        // Exact canonical internal source receipts are protected; the existing
        // normalizer additionally handles known absolute same-site URLs.
        foreach(cms_query($db,"SELECT source_url FROM core_content_import_receipts WHERE source_url<>''") as $row) {
            $address=sps_media_ref_path($row['source_url'],$site);
            if ($address!==''&&isset($wanted[$address])) ++$imports;
        }
    }
    return ['referenced_addresses'=>$linked,'scan_errors'=>count($scan['errors']),'active_document_jobs'=>$jobs,'import_receipts'=>$imports];
}
function cms_media_trash_purge_plan_inside(PDO $db,int $actor,string $site,array $selection): array {
    $inventory=cms_media_trash_purge_inventory_inside($db,$actor,$selection);
    $blockers=cms_media_trash_purge_dependencies($db,$site,$inventory['addresses'])+['protected_folders'=>$inventory['protected']];
    $ready=$inventory['counts']['roots']>0&&!array_filter($blockers);
    $stamp=hash('sha256',json_encode(['cms.media.trash.review.v1',$inventory['inventory_sha256'],$blockers],JSON_THROW_ON_ERROR));
    return $inventory+['blockers'=>$blockers,'ready'=>$ready,'stamp'=>$stamp];
}
function cms_media_trash_purge_summary(array $plan): array {
    return ['state'=>$plan['ready']?'REVIEW_READY':($plan['counts']['roots']===0?'EMPTY':'BLOCKED'),
        'stamp'=>$plan['stamp'],'counts'=>$plan['counts'],'blockers'=>$plan['blockers'],'roots'=>$plan['roots'],
        'checkpoint_required'=>true,'filesystem_reclaimed_bytes'=>null];
}
// This primitive is invoked only by the explicit checkpointed CLI service.
// It rechecks exact selection and dependencies under the common writer gate.
function cms_media_trash_purge_commit_inside(PDO $db,int $actor,string $site,array $selection,string $stamp,int $dataVersion): array {
    cms_database_reserve_writer($db);
    if ((int)$db->query('PRAGMA data_version')->fetchColumn()!==$dataVersion)
        throw new DomainException('Database changed since checkpoint; review again.');
    $plan=cms_media_trash_purge_plan_inside($db,$actor,$site,$selection);
    if (!$plan['ready']||!hash_equals($plan['stamp'],$stamp)) throw new DomainException('Purge review changed or is blocked.');
    cms_file_record_purge_inside($db,CMS_MEDIA_WORKSPACE,$plan['nodes']);
    return $plan['counts'];
}
// Site SQLite only, until the native second-backend recovery gate is admitted.
// Caller owns the existing schema, backup and module-state lock chain.
function cms_media_trash_purge_apply(PDO $db,int $actor,string $site,array $selection,string $stamp): array {
    if (PHP_SAPI!=='cli'||$db->inTransaction()||$db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite'||
        !preg_match('/^[a-f0-9]{64}$/D',$stamp)||$site!==(defined('DR')?DR:dirname(__DIR__,2)))
        throw new DomainException('Explicit local SQLite purge required.');
    $version=(int)$db->query('PRAGMA data_version')->fetchColumn();
    $plan=cms_transaction($db,static fn(PDO $db)=>cms_media_trash_purge_plan_inside($db,$actor,$site,$selection));
    if (!$plan['ready']||!hash_equals($plan['stamp'],$stamp)||(int)$db->query('PRAGMA data_version')->fetchColumn()!==$version)
        throw new DomainException('Purge review changed or is blocked.');
    $name='core-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.sqlite3';
    $path=sps_private_area('core-backups').'/'.$name;
    $checkpoint=cms_db_snapshot_file($db,$path);
    // Verify that the actual recovery image contains the exact reviewed
    // versions, structure, and all selected payload bytes before deleting.
    $copy=cms_db_connect($path,true);
    try {
        cms_transaction($copy,static function(PDO $copy)use($actor,$selection,$plan): void {
            $saved=cms_media_trash_purge_inventory_inside($copy,$actor,$selection);
            if (!hash_equals($plan['inventory_sha256'],$saved['inventory_sha256']))
                throw new DomainException('Checkpoint does not contain the reviewed inventory.');
            cms_file_record_payloads_verify($copy,$saved['verify']);
        });
    } finally {unset($copy);}
    $counts=cms_transaction($db,static fn(PDO $db)=>cms_media_trash_purge_commit_inside($db,$actor,$site,$selection,$stamp,$version));
    return ['state'=>'PURGED','stamp'=>$stamp,'counts'=>$counts,'checkpoint'=>['file'=>$name]+$checkpoint,
        'filesystem_reclaimed_bytes'=>null];
}
