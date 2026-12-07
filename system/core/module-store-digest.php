<?php
// Internal companion of module-store.php; loaded by its existing entry.

// The split-record reader is also used for bounded operational access. The
// full serialized view remains the export/backup view of these same rows.
function cms_store_digest_parts(PDO $db,array $a,?array $ids=null): array {
    if (!str_starts_with($a['space'],'module:')||$a['site']!==(defined('DR')?DR:dirname(__DIR__,2))) throw new LogicException('Local module record required.');
    cms_store_assert_clean($a);$tables=cms_store_tables($db,$a);
    if (!$tables) return ['head'=>null,'items'=>[]];
    [$records,$rowTable]=$tables;$row=cms_query($db,'SELECT format,payload FROM '.$records.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetch();
    if (!$row) return ['head'=>null,'items'=>[]];
    if ($row['format']!=='digest') throw new RuntimeException('Invalid split record format.');
    $head=json_decode($row['payload'],true,64,JSON_THROW_ON_ERROR);
    if (!is_array($head)||($head['items']??null)!==[]) throw new RuntimeException('Invalid digest head.');
    return ['head'=>$head,'items'=>$ids===[]?[]:iterator_to_array(cms_store_digest_items($db,$a,$ids),true)];
}
function cms_store_digest_items(PDO $db,array $a,?array $ids=null): iterable {
    if (!str_starts_with($a['space'],'module:')||$a['site']!==(defined('DR')?DR:dirname(__DIR__,2))) throw new LogicException('Local module record required.');
    cms_store_assert_clean($a);$tables=cms_store_tables($db,$a);
    if (!$tables) return;
    [$records,$rowTable]=$tables;
    $args=[$a['space'],$a['key']];
    $format=cms_query($db,'SELECT format FROM '.$records.' WHERE space=? AND record_key=?',$args)->fetchColumn();
    if($format===false||$ids===[]) return;
    if($format!=='digest') throw new RuntimeException('Invalid split record format.');
    $sql='SELECT item_id,position,fields_json FROM '.$rowTable.' WHERE space=? AND record_key=?';
    if ($ids!==null) {
        $ids=array_values(array_unique(array_map('cms_store_digest_id',$ids)));$rows=[];
        foreach(array_chunk($ids,400) as $batch) foreach(cms_query($db,$sql.' AND item_id IN ('.implode(',',array_fill(0,count($batch),'?')).')',[...$args,...$batch]) as $r) $rows[]=$r;
        usort($rows,static fn($a,$b)=>(int)$a['position']<=>(int)$b['position']);
        foreach($rows as $r) yield $r['item_id']=>cms_store_digest_item_decode($r['fields_json']);
        return;
    }
    // Keyset windows bound the fetched payload even with buffered PDO drivers.
    $after=-1;
    do {
        $rows=cms_query($db,$sql.' AND position>? ORDER BY position LIMIT 128',[...$args,$after])->fetchAll();
        foreach($rows as $r) {$after=(int)$r['position'];yield $r['item_id']=>cms_store_digest_item_decode($r['fields_json']);}
    } while(count($rows)===128);
}
function cms_store_digest_id($id): string {
    if (!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)) throw new InvalidArgumentException('Invalid digest candidate.');
    return $id;
}
function cms_store_digest_item_decode(string $json): array {
    $v=json_decode($json,true,64,JSON_THROW_ON_ERROR);
    if (!is_array($v)) throw new RuntimeException('Invalid digest candidate.');
    return $v;
}
function cms_store_record_upsert(PDO $db,string $records,array $a,string $format,string $payload): void {
    cms_query($db,'INSERT INTO '.$records.'(space,record_key,format,payload,updated_at) VALUES(?,?,?,?,?)
        ON CONFLICT(space,record_key) DO UPDATE SET format=excluded.format,payload=excluded.payload,updated_at=excluded.updated_at,revision='.$records.'.revision+1',
        [$a['space'],$a['key'],$format,$payload,time()]);
}
// Caller owns the existing writer snapshot. Only selected rows may be
// changed or deleted; new rows append. No rebuilding a giant JSON catalogue.
function cms_store_digest_delta(PDO $db,array $a,?array $oldHead,array $head,array $old,array $next): void {
    if (!str_starts_with($a['space'],'module:')||$a['site']!==(defined('DR')?DR:dirname(__DIR__,2))) throw new LogicException('Local module record required.');
    if (!$db->inTransaction()) throw new LogicException('Record transaction required.');
    if (($head['items']??null)!==[]) throw new LogicException('Invalid digest head.');
    cms_store_assert_clean($a);
    $updates=[];foreach($next as $id=>$item) {
        cms_store_digest_id($id);if(!is_array($item)) throw new InvalidArgumentException('Invalid digest item.');
        if(!array_key_exists($id,$old)||$old[$id]!==$item) $updates[$id]=json_encode($item,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
    $removed=array_diff_key($old,$next);
    if ($oldHead!==null&&$oldHead===$head&&!$updates&&!$removed) return;
    [$records,$rowTable]=cms_store_tables($db,$a,true)??throw new RuntimeException('Missing module tables.');
    cms_store_record_upsert($db,$records,$a,'digest',json_encode($head,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    $args=[$a['space'],$a['key']];
    foreach($removed as $id=>$unused) cms_query($db,'DELETE FROM '.$rowTable.' WHERE space=? AND record_key=? AND item_id=?',[...$args,$id]);
    $last=null;
    foreach($updates as $id=>$json) {
        if(array_key_exists($id,$old)) {
            if(cms_query($db,'UPDATE '.$rowTable.' SET fields_json=? WHERE space=? AND record_key=? AND item_id=?',[$json,...$args,$id])->rowCount()!==1) throw new DomainException('Digest candidate changed.');
        } else {
            $last??=(int)cms_query($db,'SELECT coalesce(max(position),-1) FROM '.$rowTable.' WHERE space=? AND record_key=?',$args)->fetchColumn();
            if($last===PHP_INT_MAX) throw new RuntimeException('Digest sequence exhausted.');
            cms_query($db,'INSERT INTO '.$rowTable.'(space,record_key,item_id,position,fields_json) VALUES(?,?,?,?,?)',[...$args,$id,++$last,$json]);
        }
    }
}
