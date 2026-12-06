<?php
require_once __DIR__.'/module-catalog.php';
require_once __DIR__.'/services.php';
require_once __DIR__.'/dictionary.php';
require_once __DIR__.'/pages.php';
require_once __DIR__.'/history-store.php';
// Logical record repository. Legacy editorial interfaces still identify
// records by names, but these namespaces have only one durable backend: SQLite.
// Actual files (uploads, code, lock files, caches) keep filesystem semantics.
function cms_store_address(string $path): ?array {
    if ($path===''||$path[0]!=='/'||preg_match('/[\x00-\x1f]/',$path)) return null;
    // Resolve the actual site boundary, not the first or last directory
    // named data. A record key or a media directory may also contain data.
    $local=defined('DR')?DR:dirname(__DIR__,2);
    $source=dirname(__DIR__,2);$candidates=[];$offset=0;
    $layout=static function(string $root): bool {
        $marker=$root.'/data/layout.json';
        return is_file($marker)&&realpath($marker)===$marker;
    };
    while (($at=strpos($path,'/data/',$offset))!==false) {
        $offset=$at+5;
        if (!$at||$offset+1>=strlen($path)) continue;
        $root=substr($path,0,$at);$rest=substr($path,$at+6);
        $candidates[]=[$root,$rest];
        if ($root!==$local&&$root!==$source&&!$layout($root)) continue;
        // Recovery stages are independent, sealed site roots inside temp.
        if (preg_match('~^temp/restore/([^/]+)/data/(.+)$~D',$rest,$stage)
            &&!in_array($stage[1],['.','..'],true)) {
            $nested=$root.'/data/temp/restore/'.$stage[1];
            if ($layout($nested)) {$root=$nested;$rest=$stage[2];}
        }
        $site=$root;$relative=$rest;break;
    }
    if (!isset($site)) {
        if (count($candidates)===1) [$site,$relative]=$candidates[0];
        elseif (!$candidates) return null;
        else {
            foreach($candidates as [,$rest])
                if (preg_match('~^(?:modules|pages|navigation|config|history|private)/~D',$rest))
                    throw new InvalidArgumentException('Ambiguous site data root.');
            return null;
        }
    }
    if (str_contains($relative,'\\')||preg_match('~(?:^|/)(?:\.{1,2}|)(?:/|$)~',$relative)) {
        if (str_starts_with($relative,'modules/')||str_starts_with($relative,'history/')||str_starts_with($relative,'private/')) throw new InvalidArgumentException('Invalid record address.');
        return null;
    }
    if (preg_match('~^modules/([a-z0-9][a-z0-9._-]*)/(.+\.(?:dat|json|txt|html?|ini))$~D',$relative,$a)) {
        if (!cms_module_id_valid($a[1])||cms_core_package($a[1])) throw new InvalidArgumentException('Invalid module namespace.');
        $space='module:'.$a[1];$key=$a[2];
    } elseif (preg_match('~^pages/(list\.dat|(?:cfg_|page_)[a-zA-Z0-9._-]+\.dat)$~D',$relative,$a)) {
        $space='pages';$key=$a[1];
    } elseif (preg_match('~^navigation/([a-zA-Z0-9._-]+\.dat)$~D',$relative,$a)) {
        $space='navigation';$key=$a[1];
    } elseif (preg_match('~^config/(module-state\.dat|languages\.json|config\.dat|site-profile\.json|block-settings\.json|editors\.json|search\.json|sitemap\.json|structure-functions\.json|file-policy\.json|ui-surfaces\.json)$~D',$relative,$a)) {
        $space='core';$key=$a[1];
    } elseif (preg_match('~^history/((?:material/c-[a-f0-9]{32}/[1-9][0-9]*|translation/[a-f0-9]{64}/[1-9][0-9]*|page/[a-f0-9]{32}/[0-9a-f-]+|template/[a-f0-9]{64}/[a-f0-9]{64})\.dat)$~D',$relative,$a)) {
        $space='history';$key=$a[1];
    } elseif (preg_match('~^private/editor-drafts/([a-f0-9]{64}\.json)$~D',$relative,$a)) {
        $space='drafts';$key=$a[1];
    } elseif (preg_match('~^private/(ai/(?:connection\.json|prompts/'.CMS_LOCALE_PATTERN.'/[a-z][a-z0-9-]*\.json)|messengers/connection\.json|network/profiles\.json|discussion-bridge/[a-z][a-z0-9-]*/[a-z0-9_-]+/(?:map|root|actor|account|challenge|in|out)/[a-z0-9_-]+(?:/[a-z0-9_-]+)*\.json|connections/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*/[a-f0-9]{64}\.json|backup-policy\.json|events/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*\.json)$~D',$relative,$a)) {
        $space='private';$key=$a[1];
    } elseif (str_starts_with($relative,'private/ai/prompts/')) throw new InvalidArgumentException('Invalid prompt record address.');
    else return null;
    if (!preg_match('~^[a-zA-Z0-9_-][a-zA-Z0-9._/-]*$~D',$key)||preg_match('~(?:^|/)\.|//~',$key))
        throw new InvalidArgumentException('Invalid logical record key.');
    return ['site'=>$site,'relative'=>$relative,'space'=>$space,'key'=>$key];
}
function cms_store_defaults(): array {
    static $defaults=null;
    if ($defaults!==null) return $defaults;
    $raw=file_get_contents(__DIR__.'/module-defaults.json');
    if ($raw===false) throw new RuntimeException('Missing built-in defaults.');
    $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Invalid built-in defaults.');
    foreach($data as $key=>$bytes) if (!is_string($key)||!is_string($bytes)) throw new RuntimeException('Invalid default record.');
    return $defaults=$data;
}
function cms_store_default(array $a): ?string {
    if ($a['space']==='core') return cms_store_defaults()['@core/'.$a['key']]??null;
    if (!str_starts_with($a['space'],'module:')) return null;
    return cms_store_defaults()[substr($a['space'],7).'/'.$a['key']]??null;
}
function cms_store_relative(string $space,string $key): string {
    return match(true) {
        str_starts_with($space,'module:')=>'modules/'.substr($space,7).'/'.$key,
        $space==='core'=>'config/'.$key,
        $space==='pages'=>'pages/'.$key,
        $space==='navigation'=>'navigation/'.$key,
        $space==='history'=>'history/'.$key,
        $space==='drafts'=>'private/editor-drafts/'.$key,
        $space==='private'=>'private/'.$key,
        default=>throw new RuntimeException('Unknown record namespace.')
    };
}
function cms_store_db(string $site,bool $write=false): ?PDO {
    require_once __DIR__.'/db.php';
    $local=defined('DR')?DR:dirname(__DIR__,2);
    if ($site===$local) return $write||cms_db_exists()?cms_db():null;
    if ($write) throw new RuntimeException('Cannot write another site.');
    return cms_db_read_existing($site);
}
function cms_store_assert_clean(array $a): void {
    // Refuse an accidental deployment over a legacy record. No imported data.
    $path=sps_data_path($a['relative'],$a['site']);
    if (file_exists($path)||is_link($path)) throw new RuntimeException('This distribution requires empty module data directories.');
}
// Runtime identifiers are derived only from a validated package ID and
// checked against the ownership registry. No user-supplied SQL identifiers.
function cms_store_tables(PDO $db,array $a,bool $write=false): ?array {
    if ($a['space']==='history') throw new LogicException('Use the history store.');
    if (!str_starts_with($a['space'],'module:'))
        return ['core_records','core_record_rows'];
    $id=substr($a['space'],7);$prefix=cms_module_prefix($id);
    $r=cms_module_installed($db,$id);
    if ($write) {
        $p=cms_module_package($id);
        if ($p['storage']!=='records') throw new DomainException('Module uses a different storage contract.');
        if (!$r) {cms_module_prepare_inside($db,$id);$r=cms_module_installed($db,$id);}
        if ((int)$r['version']!==$p['schema_version']||$r['storage']!==$p['storage']) throw new RuntimeException('Module schema update required.');
        cms_module_runtime_check($db,$p,$r);
    }
    if (!$r||$r['storage']!=='records') return null;
    if ($r['table_prefix']!==$prefix) throw new RuntimeException('Invalid module table ownership.');
    if (!$write&&isset(cms_module_discovery()['packages'][$id])) cms_module_runtime_check($db,cms_module_package($id),$r);
    return [$prefix.'records',$prefix.'record_rows'];
}
// Compare-and-set identity for existing logical records; never exposes payload.
function cms_store_record_revision(PDO $db,array $a): int {
    if($a['site']!==(defined('DR')?DR:dirname(__DIR__,2))||!in_array($a['space'],['core'],true)&&!str_starts_with($a['space'],'module:'))
        throw new LogicException('Local configuration record required.');
    cms_store_assert_clean($a);$tables=cms_store_tables($db,$a);
    if(!$tables) return 0;
    $revision=cms_query($db,'SELECT revision FROM '.$tables[0].' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetchColumn();
    return $revision===false?0:(int)$revision;
}
function cms_store_read(array $a,?PDO $snapshot=null): ?string {
    if ($snapshot!==null&&($a['site']!==(defined('DR')?DR:dirname(__DIR__,2))||in_array($a['space'],['pages','navigation'],true)))
        throw new LogicException('Record snapshot context mismatch.');
    cms_store_assert_clean($a);
    if ($a['space']==='pages') return cms_page_record_read($a);
    if ($a['space']==='navigation') {require_once __DIR__.'/navigation.php';return cms_nav_record_read($a);}
    $db=$snapshot??cms_store_db($a['site']);
    if ($a['space']==='history') {
        [$kind,$subject,$version]=cms_history_logical_identity($a['key']);
        return $db?cms_history_read_raw($db,$kind,$subject,$version):null;
    }
    if (!$db||!($tables=cms_store_tables($db,$a))) return cms_store_default($a);
    [$records,$rowTable]=$tables;
    $row=cms_query($db,'SELECT format,payload FROM '.$records.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetch();
    if (!$row) return cms_store_default($a);
    $items=in_array($row['format'],['digest','rows'],true)?cms_query($db,'SELECT item_id,fields_json FROM '.$rowTable.' WHERE space=? AND record_key=? ORDER BY position',[$a['space'],$a['key']]):[];
    return cms_store_render_record($row,$items);
}
// One serialization contract for interactive reads and inventory/audit scans.
function cms_store_render_record(array $row,iterable $items): string {
    if ($row['format']==='digest') {
        $head=json_decode($row['payload'],true,64,JSON_THROW_ON_ERROR);
        if (!is_array($head)||($head['items']??null)!==[]) throw new RuntimeException('Invalid digest head.');
        foreach($items as $item) $head['items'][$item['item_id']]=json_decode($item['fields_json'],true,64,JSON_THROW_ON_ERROR);
        return json_encode($head,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    if ($row['format']!=='rows') return $row['payload'];
    $lines=[];
    foreach($items as $item) {
        $fields=json_decode($item['fields_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($fields)||!array_is_list($fields)||!$fields) throw new RuntimeException('Invalid stored record fields.');
        $lines[]=implode('^',$fields);
    }
    return $lines?implode("\n",$lines)."\n":'';
}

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
        ON CONFLICT(space,record_key) DO UPDATE SET format=excluded.format,payload=excluded.payload,updated_at=excluded.updated_at,revision=revision+1',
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
// Serialize logical record read/modify/write with the SQLite writer lock.
// Trusted callbacks can append receipts in the same transaction; no I/O.
function cms_store_reserve_inside(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Record transaction required.');
    $db->exec('UPDATE core_records SET revision=revision WHERE 0');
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
function cms_store_exists(array $a): bool {
    cms_store_assert_clean($a);
    if (in_array($a['space'],['pages','navigation'],true)) return cms_store_read($a)!==null;
    if (cms_store_default($a)!==null) return true;
    $db=cms_store_db($a['site']);
    if ($a['space']==='history') return $db!==null&&cms_history_time($db,...cms_history_logical_identity($a['key']))!==false;
    if (!$db||!($tables=cms_store_tables($db,$a))) return false;
    [$records]=$tables;
    return cms_query($db,'SELECT 1 FROM '.$records.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetchColumn()!==false;
}
function cms_store_time(array $a): int|false {
    cms_store_assert_clean($a);
    if (in_array($a['space'],['pages','navigation'],true)) return cms_store_read($a)!==null?0:false;$db=cms_store_db($a['site']);
    if ($a['space']==='history') return $db?cms_history_time($db,...cms_history_logical_identity($a['key'])):false;
    $tables=$db?cms_store_tables($db,$a):null;$records=$tables[0]??null;
    $value=$records!==null?cms_query($db,'SELECT updated_at FROM '.$records.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetchColumn():false;
    return $value!==false?(int)$value:(cms_store_default($a)!==null?0:false);
}
function cms_store_glob(string $pattern,int $flags=0): array|false {
    $dir=dirname($pattern);
    $probe=str_ends_with($dir,'/private/editor-drafts')?str_repeat('0',64).'.json':
        (str_contains($dir,'/data/history/template/')?str_repeat('0',64).'.dat':
        ((str_contains($dir,'/data/history/material/')||str_contains($dir,'/data/history/translation/'))?'1.dat':
        (str_contains($dir,'/data/history/')?'00000000-000000-000000-00000000.dat':'probe.dat')));
    $a=cms_store_address($dir.'/'.$probe);
    if ($a===null) return glob($pattern,$flags);
    if ($a['space']==='navigation') {
        require_once __DIR__.'/navigation.php';
        $out=[];foreach(cms_nav_record_keys($a['site']) as $key) if (fnmatch(basename($pattern),$key)) $out[]=$dir.'/'.$key;
        return $out;
    }
    if ($flags&~(GLOB_NOSORT|GLOB_NOCHECK)) throw new InvalidArgumentException('Unsupported record enumeration flag.');
    $out=[];$name=basename($pattern);$prefix=dirname($a['key']);$prefix=$prefix==='.'?'':$prefix.'/';
    $db=cms_store_db($a['site']);
    if ($a['space']==='history') {
        [$kind,$subject]=cms_history_logical_identity($a['key']);
        if ($db) foreach(cms_history_list($db,$kind,$subject) as $row) {
            $tail=$row['version'].'.dat';if (fnmatch($name,$tail)) $out[]=$dir.'/'.$tail;
        }
    } elseif ($db&&($tables=cms_store_tables($db,$a))) {
        [$records]=$tables;
        foreach(cms_query($db,'SELECT record_key FROM '.$records.' WHERE space=? AND substr(record_key,1,?)=? ORDER BY record_key',[$a['space'],strlen($prefix),$prefix]) as $row) {
            $tail=substr($row['record_key'],strlen($prefix));
            if (!str_contains($tail,'/')&&fnmatch($name,$tail)) $out[]=$dir.'/'.$tail;
        }
    }
    if (str_starts_with($a['space'],'module:')) {
        $p=substr($a['space'],7).'/'.$prefix;
        foreach(cms_store_defaults() as $key=>$v) if (str_starts_with($key,$p)) {
            $tail=substr($key,strlen($p));$path=$dir.'/'.$tail;
            if (!str_contains($tail,'/')&&fnmatch($name,$tail)&&!in_array($path,$out,true)) $out[]=$path;
        }
    }
    if (!($flags&GLOB_NOSORT)) sort($out,SORT_STRING);
    return !$out&&($flags&GLOB_NOCHECK)?[$pattern]:$out;
}
function cms_record_exists($path): bool {
    $a=is_string($path)?cms_store_address($path):null;
    return $a===null?file_exists($path):cms_store_exists($a);
}
function cms_record_is_file($path): bool {
    $a=is_string($path)?cms_store_address($path):null;
    return $a===null?is_file($path):cms_store_exists($a);
}
function cms_record_contents($path,...$args): string|false {
    $a=is_string($path)?cms_store_address($path):null;
    if ($a===null) return file_get_contents($path,...$args);
    $v=cms_store_read($a);
    if ($v===null) return false;
    if (isset($args[2])||isset($args[3])) return isset($args[3])?substr($v,(int)($args[2]??0),(int)$args[3]):substr($v,(int)$args[2]);
    return $v;
}
function cms_record_size($path): int|false {
    $a=is_string($path)?cms_store_address($path):null;
    if ($a===null) return filesize($path);
    $v=cms_store_read($a);return $v===null?false:strlen($v);
}
function cms_record_time($path): int|false {
    $a=is_string($path)?cms_store_address($path):null;
    return $a===null?filemtime($path):cms_store_time($a);
}
function cms_record_unlink($path): bool {
    $a=is_string($path)?cms_store_address($path):null;
    return $a===null?unlink($path):cms_store_delete($a);
}
function cms_record_lines($path,int $flags=0,$context=null): array|false {
    $a=is_string($path)?cms_store_address($path):null;
    if ($a===null) return $context===null?file($path,$flags):file($path,$flags,$context);
    $raw=cms_store_read($a);if ($raw===null) return false;
    if ($raw==='') return [];
    $lines=explode("\n",$raw);$last=array_pop($lines);$out=[];
    foreach($lines as $line) {
        if (($flags&FILE_SKIP_EMPTY_LINES)&&rtrim($line,"\r")==='') continue;
        $out[]=($flags&FILE_IGNORE_NEW_LINES)?rtrim($line,"\r"):$line."\n";
    }
    if ($last!=='') $out[]=($flags&FILE_IGNORE_NEW_LINES)?rtrim($last,"\r"):$last;
    return $out;
}
function cms_record_put_contents($path,$data,int $flags=0,$context=null): int|false {
    $a=is_string($path)?cms_store_address($path):null;
    if ($a===null) return $context===null?file_put_contents($path,$data,$flags):file_put_contents($path,$data,$flags,$context);
    if (!is_string($data)) throw new InvalidArgumentException('Invalid logical record content.');
    $db=cms_store_db($a['site'],true);
    $write=static function(PDO $db) use($a,$data,$flags) {
        $bytes=($flags&FILE_APPEND)?(cms_store_read($a)??'').$data:$data;
        cms_store_write_inside($db,$a,$bytes);return strlen($data);
    };
    return $db->inTransaction()?$write($db):cms_transaction($db,$write);
}
