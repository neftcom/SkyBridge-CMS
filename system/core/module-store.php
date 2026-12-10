<?php
require_once __DIR__.'/module-store-digest.php';
require_once __DIR__.'/module-store-write.php';
require_once __DIR__.'/module-store-compat.php';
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
    } elseif (preg_match('~^config/(module-state\.dat|languages\.json|config\.dat|site-profile\.json|block-settings\.json|editors\.json|search\.json|sitemap\.json|structure-functions\.json|file-policy\.json|ui-surfaces\.json|visualizer\.json)$~D',$relative,$a)) {
        $space='core';$key=$a[1];
    } elseif (preg_match('~^history/((?:material/c-[a-f0-9]{32}/[1-9][0-9]*|translation/[a-f0-9]{64}/[1-9][0-9]*|page/[a-f0-9]{32}/[0-9a-f-]+|template/[a-f0-9]{64}/[a-f0-9]{64})\.dat)$~D',$relative,$a)) {
        $space='history';$key=$a[1];
    } elseif (preg_match('~^private/editor-drafts/([a-f0-9]{64}\.json)$~D',$relative,$a)) {
        $space='drafts';$key=$a[1];
    } elseif (preg_match('~^private/(ai/(?:connection\.json|prompts/'.CMS_LOCALE_PATTERN.'/[a-z][a-z0-9-]*\.json)|messengers/connection\.json|service-data/[a-z][a-z0-9]*(?:-[a-z0-9]+)*/[a-f0-9]{64}\.json|network/profiles\.json|geodata/catalog\.json|discussion-bridge/[a-z][a-z0-9-]*/[a-z0-9_-]+/(?:map|root|actor|account|challenge|in|out)/[a-z0-9_-]+(?:/[a-z0-9_-]+)*\.json|connections/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*/[a-f0-9]{64}\.json|document-vision/[a-f0-9]{64}\.json|backup-policy\.json|events/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*\.json)$~D',$relative,$a)) {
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
// A revision and its payload must come from the same authorized snapshot.
function cms_store_record_snapshot(PDO $db,array $a): array {
    if(!$db->inTransaction()||$a['site']!==(defined('DR')?DR:dirname(__DIR__,2))||
        (!in_array($a['space'],['core'],true)&&!str_starts_with($a['space'],'module:')))
        throw new LogicException('Local configuration snapshot required.');
    cms_store_assert_clean($a);$tables=cms_store_tables($db,$a);
    if(!$tables) return ['revision'=>0,'payload'=>cms_store_default($a)];
    return cms_store_read_record($db,$a,$tables,true);
}
// Shared payload decoding for ordinary and revision-bound reads.
function cms_store_read_record(PDO $db,array $a,array $tables,bool $withRevision=false): array {
    [$records,$rowTable]=$tables;
    $row=cms_query($db,'SELECT '.($withRevision?'revision,':'').'format,payload FROM '.$records.' WHERE space=? AND record_key=?',[$a['space'],$a['key']])->fetch();
    if(!$row) return ['revision'=>0,'payload'=>cms_store_default($a)];
    $items=in_array($row['format'],['digest','rows'],true)?cms_query($db,
        'SELECT item_id,fields_json FROM '.$rowTable.' WHERE space=? AND record_key=? ORDER BY position',[$a['space'],$a['key']]):[];
    return ['revision'=>$withRevision?(int)$row['revision']:null,'payload'=>cms_store_render_record($row,$items)];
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
    return cms_store_read_record($db,$a,$tables)['payload'];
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
