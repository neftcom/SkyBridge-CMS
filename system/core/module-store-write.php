<?php
// Internal companion of module-store.php; loaded by its existing entry.

function cms_store_write_inside(PDO $db,array $a,string $bytes): void {
    if (!$db->inTransaction()) throw new LogicException('Record transaction required.');
    if (in_array($a['space'],['history','drafts'],true)) throw new LogicException('Use the history and draft writer.');
    cms_store_assert_clean($a);
    if ($a['space']==='pages') {cms_page_body_write_inside($db,$a,$bytes);return;}
    if ($a['space']==='navigation') {require_once __DIR__.'/navigation.php';cms_nav_record_write($db,$a,$bytes);return;}
    if ($a['key']==='defaults.json') throw new DomainException('Built-in defaults are read-only.');
    if ($a['space']==='core'&&$a['key']==='languages.json'&&class_exists('CmsLanguageView',false))
        CmsLanguageView::invalidate();
    if ($a['space']==='core'&&$a['key']==='config.dat') {
        $config=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($config)||array_intersect(['adminEmail','adminPassword','adminRecoveryHash'],array_keys($config))) throw new InvalidArgumentException('Owner credentials belong to the account store.');
    }
    if (!preg_match('//u',$bytes)||str_contains($bytes,"\0")) throw new InvalidArgumentException('Logical records must be UTF-8 text.');
    [$records,$rowTable]=cms_store_tables($db,$a,true)??throw new RuntimeException('Missing module tables.');
    $format='text';$payload=$bytes;$rows=null;$items=null;
    $kind=str_starts_with($a['space'],'module:')?substr($a['space'],7):'';
    $media=cms_module_discovery()['packages'][$kind]['capabilities']['media']??null;
    $mediaCatalog=($media['source']??null)==='catalog';
    if ($a['key']==='list.dat'&&$mediaCatalog) {
        require_once dirname(__DIR__).'/content-index.php';
        $rows=sps_content_index_decode($bytes);$format='rows';$payload='';
    } elseif ($kind==='news-digest'&&$a['key']==='catalog.dat') {
        $head=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
        if (!is_array($head)||!is_array($head['items']??null)) throw new InvalidArgumentException('Invalid digest catalog.');
        $items=$head['items'];$head['items']=[];
        $format='digest';$payload=json_encode($head,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    } else {
        $v=json_decode($bytes,true,512);
        if (json_last_error()===JSON_ERROR_NONE&&is_array($v)) $format='json';
        elseif (str_ends_with($a['key'],'.json')) throw new InvalidArgumentException('Invalid JSON record.');
    }
    cms_store_record_upsert($db,$records,$a,$format,$payload);
    $changed=[];
    if ($rows!==null||$items!==null) {
        $next=[];
        if ($items!==null) {
            $pos=0;
            foreach($items as $id=>$item) {
                cms_store_digest_id($id);if(!is_array($item)) throw new InvalidArgumentException('Invalid digest candidate.');
                $next[$id]=['position'=>$pos++,'fields_json'=>json_encode($item,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)];
            }
        }
        foreach($rows??[] as $pos=>$line) {
            $fields=explode('^',$line);
            $next[$fields[0]]=['position'=>$pos,'fields_json'=>json_encode($fields,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)];
        }
        $changed=cms_store_sync_rows($db,$a,$next);
    }
    if ($mediaCatalog) {
        require_once __DIR__.'/media-catalog.php';
        cms_media_catalog_changed($db,$a,$changed);
    }
}
// Change only the affected rows. Reserve a disjoint position range during
// reorder, so UNIQUE(space,key,position) remains true throughout the edit.
function cms_store_sync_rows(PDO $db,array $a,array $next): array {
    [, $rowTable]=cms_store_tables($db,$a,true)??throw new RuntimeException('Missing module tables.');
    $old=[];$max=count($next);
    foreach(cms_query($db,'SELECT item_id,position,fields_json FROM '.$rowTable.' WHERE space=? AND record_key=?',[$a['space'],$a['key']]) as $row) {
        $old[$row['item_id']]=['position'=>(int)$row['position'],'fields_json'=>$row['fields_json']];
        $max=max($max,(int)$row['position']);
    }
    if ($max>intdiv(PHP_INT_MAX-1,2)) throw new RuntimeException('Invalid catalog position.');
    $offset=$max+1;$changed=[];
    foreach($old as $id=>$value) {
        if (!isset($next[$id])) {
            cms_query($db,'DELETE FROM '.$rowTable.' WHERE space=? AND record_key=? AND item_id=?',[$a['space'],$a['key'],(string)$id]);
            $changed[]=(string)$id;
        }
        elseif ($value['position']!==$next[$id]['position'])
            cms_query($db,'UPDATE '.$rowTable.' SET position=? WHERE space=? AND record_key=? AND item_id=?',[$offset+$value['position'],$a['space'],$a['key'],(string)$id]);
    }
    $q=$db->prepare('INSERT INTO '.$rowTable.'(space,record_key,item_id,position,fields_json) VALUES(?,?,?,?,?)
        ON CONFLICT(space,record_key,item_id) DO UPDATE SET position=excluded.position,fields_json=excluded.fields_json');
    foreach($next as $id=>$value) if (($old[$id]??null)!==$value) {
        $q->execute([$a['space'],$a['key'],(string)$id,$value['position'],$value['fields_json']]);
        if (($old[$id]['fields_json']??null)!==$value['fields_json']) $changed[]=(string)$id;
    }
    return $changed;
}
// Serialize logical record read/modify/write through the core write barrier.
// Trusted callbacks can append receipts in the same transaction; no I/O.
function cms_store_reserve_inside(PDO $db): void {
    require_once dirname(__DIR__).'/database/adapter.php';
    cms_database_reserve_writer($db);
}
function cms_store_mutate_module(PDO $db,array $a,callable $change): mixed {
    if (!str_starts_with($a['space']??'','module:')||
        ($a['site']??null)!==(defined('DR')?DR:dirname(__DIR__,2)))
        throw new LogicException('Local module record required.');
    $write=static function(PDO $db) use($a,$change) {
        cms_store_reserve_inside($db);
        $raw=cms_store_read($a,$db);
        [$bytes,$result]=$change($raw,$db);
        if (!is_string($bytes)) throw new LogicException('Invalid record mutation result.');
        if ($bytes!==$raw) cms_store_write_inside($db,$a,$bytes);
        return $result;
    };
    return $db->inTransaction()?$write($db):cms_transaction($db,$write);
}
function cms_store_write(array $a,string $bytes): void {
    $db=cms_store_db($a['site'],true);
    if ($db->inTransaction()) cms_store_write_inside($db,$a,$bytes);
    else cms_transaction($db,static fn(PDO $db)=>cms_store_write_inside($db,$a,$bytes));
}
function cms_store_delete(array $a): bool {
    if (in_array($a['space'],['history','drafts'],true)) throw new LogicException('Use the history and draft writer.');
    cms_store_assert_clean($a);
    if ($a['space']==='pages') throw new LogicException('Delete pages through the page service.');
    if ($a['space']==='navigation') {require_once __DIR__.'/navigation.php';return cms_nav_record_delete($a);}
    if (cms_store_default($a)!==null) throw new DomainException('Built-in record cannot be removed.');
    $db=cms_store_db($a['site']);
    if (!$db||!($tables=cms_store_tables($db,$a))) return false;
    [$records,$rowTable]=$tables;
    $delete=static function(PDO $db) use($a,$records,$rowTable): bool {
        $changed=[];
        if ($a['key']==='list.dat') $changed=cms_query($db,'SELECT item_id FROM '.$rowTable.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetchAll(PDO::FETCH_COLUMN);
        $deleted=cms_query($db,'DELETE FROM '.$records.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->rowCount()===1;
        if ($deleted) {
            require_once __DIR__.'/media-catalog.php';
            cms_media_catalog_changed($db,$a,$changed);
        }
        return $deleted;
    };
    return $db->inTransaction()?$delete($db):cms_transaction($db,$delete);
}
