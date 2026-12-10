<?php
require_once dirname(__DIR__).'/core/record-inventory.php';
require_once dirname(__DIR__).'/core/media-references.php';
require_once __DIR__.'/paths.php';
require_once __DIR__.'/media-access.php';
require_once __DIR__.'/media-location.php';
require_once __DIR__.'/reference-matcher.php';
require_once __DIR__.'/record-io.php';
require_once __DIR__.'/file-tree-disk.php';

// Inventory is advisory. Never infer deletion safety from public visibility:
// hidden records, history, drafts and legacy aliases also own their files.
function sps_usage_relative(string $site,string $path): string {
    return cms_media_relative_path($path,$site);
}
function sps_usage_inventory(string $site): array {
    return cms_media_snapshot($site,static fn(PDO $db)=>cms_media_record_inventory($db))??[];
}
function sps_usage_text(string $raw): string {
    // Existing data combines HTML, JSON, delimited records and URL-encoded JSON.
    // Keep literal and decoded representations; false positives are preferable
    // to moving a file still referenced by a nonpublic material.
    $text=str_replace('\/','/',$raw);
    for ($i=0;$i<2;$i++) {
        $next=html_entity_decode(rawurldecode($text),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $next=str_replace('\/','/',$next);
        $next=preg_replace_callback('/(?:\\\\u[0-9a-fA-F]{4})+/',static function($m) {
            $value=json_decode('"'.$m[0].'"',true);
            return is_string($value)?$value:$m[0];
        },$next) ?? $next;
        if ($next===$text) break;
        $text=$next;
    }
    return $raw."\n".$text;
}
function sps_usage_sources(string $site): iterable {
    // Literal references in deployed templates and modules are also protected.
    foreach (['templates','modules'] as $relative) {
        $dir=$site.'/'.$relative;
        if (!is_dir($dir)) continue;
        foreach(cms_file_disk_walk($dir) as $entry)
            if ($entry['kind']==='file'&&preg_match('/\.(?:php|dat|json|ini|html?|js|css)$/iD',$entry['node_id'])) yield $entry['node_id'];
    }
}
// Report only concrete local media links from editorial data, not dynamic
// expressions in source code. Historical/draft links are labelled separately.
function sps_usage_missing_links(string $site,string $text,?array $inventory=null): array {
    $pattern=<<<'REGEX'
~(?<![\w/])(?:https?://[^\s/<>"']+)?/?files/[^<>"'\r\n^?&#\\\[\]{}]*?\.(?:pdf|jpe?g|png|webp|gif|zip|txt|mp4|svg|docx?|xlsx?|pptx?)(?=$|[\s<>"'^?&#\\\[\]{}),;])~iu
REGEX;
    $count=preg_match_all($pattern,$text,$matches);
    if ($count===false) throw new RuntimeException('Не удалось разобрать ссылки в источнике.');
    if ($count===0) return [];
    $missing=[];
    foreach($matches[0] as $url) {
        $relative=sps_media_ref_path($url,$site);
        if ($relative==='') continue;
        if ($inventory===null) $inventory=sps_usage_inventory($site);
        if (!isset($inventory[$relative])) $missing[$relative]=true;
    }
    return array_keys($missing);
}
function sps_usage_records(string $site,?PDO $db): iterable {
    yield from cms_inventory_records($site,$db);
    foreach(sps_usage_sources($site) as $path) yield $path=>null;
}
function sps_usage_references(string $site,array $relatives,bool $checkMissing=false): array {
    try {
        $db=cms_media_read_existing($site);
        if (!$db) return sps_usage_references_snapshot($site,$relatives,$checkMissing,null);
        $read=static fn(PDO $db)=>sps_usage_references_snapshot($site,$relatives,$checkMissing,$db);
        return $db->inTransaction()?$read($db):cms_transaction($db,$read);
    } catch(Throwable $error) {
        return ['references'=>array_fill_keys(array_unique($relatives),[]),'errors'=>['Проверка источников не завершена: '.$error->getMessage()],'missing'=>[]];
    }
}
function sps_usage_references_snapshot(string $site,array $relatives,bool $checkMissing,?PDO $db,?array $inventory=null): array {
    if ($db!==null&&!$db->inTransaction()) throw new LogicException('Media inventory snapshot required.');
    $refs=array_fill_keys(array_unique($relatives),[]);$errors=[];$missing=[];$total=0;
    if (!$refs && !$checkMissing) return ['references'=>$refs,'errors'=>$errors,'missing'=>$missing];
    try {
        if ($checkMissing&&$inventory===null) $inventory=$db?cms_media_record_inventory($db):[];
        if ($db) foreach(cms_media_usage_sources($site,array_keys($refs),$db) as $relative=>$sources) $refs[$relative]=array_merge($refs[$relative],$sources);
        $matcher=new CmsFileReferenceMatcher(array_map('strval',array_keys($refs)));
        foreach(sps_usage_records($site,$db) as $file=>$logical) {
            $label=substr($file,strlen($site)+1);
            $limit=min(16*1024*1024,256*1024*1024-$total);
            try {
                // Logical records were reconstructed directly by the inventory
                // cursors. Disk sources still use the verified bounded reader.
                $raw=$logical??sps_record_read_bytes($file,false,null,$limit);
                if (strlen($raw)>$limit) throw new LengthException('Record read budget exceeded.');
            } catch(LengthException $e) {$errors[]='Не проверен источник: '.$label;continue;}
            catch(RuntimeException $e) {$errors[]='Не прочитан источник: '.$label;continue;}
            $total+=strlen($raw);
            if (preg_match('~^data/modules/[^/]+/trash/[a-f0-9]{32}\.json$~D',$label)) {
                $errors[]='Не проверен источник: '.$label;continue;
            }
            $text=sps_usage_text($raw);
            if ($checkMissing && str_starts_with($label,'data/')) {
                foreach(sps_usage_missing_links($site,$text,$inventory) as $relative) $missing[$relative][$label]=true;
            }
            foreach($matcher->matches($text) as $relative=>$_) $refs[$relative][]=$label;
        }
    } catch(Throwable $error) {$errors[]='Проверка источников не завершена: '.$error->getMessage();}
    foreach($missing as &$sources) $sources=array_keys($sources);
    unset($sources);ksort($missing,SORT_STRING);
    return ['references'=>$refs,'errors'=>$errors,'missing'=>$missing];
}
function sps_usage_report(string $site): array {
    [$inventory,$scan]=cms_media_snapshot($site,static function(PDO $db)use($site): array {
        $inventory=cms_media_record_inventory($db);
        return [$inventory,sps_usage_references_snapshot($site,array_keys($inventory),true,$db,$inventory)];
    })??throw new DomainException('Media audit requires an available database.');
    $bySize=[];$bytes=0;$candidates=[];$used=0;
    foreach ($inventory as $relative=>$entry) {
        $bytes+=$entry['bytes'];$bySize[$entry['bytes']][]=$relative;
        if ($scan['references'][$relative]) ++$used;else $candidates[]=$relative;
    }
    $duplicates=[];
    foreach ($bySize as $group) {
        if (count($group)<2) continue;
        $byHash=[];
        foreach ($group as $relative) {
            try {
                $hash=$inventory[$relative]['sha256'];
                if (!preg_match('/^[0-9a-f]{64}$/D',$hash)) throw new RuntimeException('Invalid file receipt.');
            } catch(RuntimeException $e) {$scan['errors'][]='Не удалось проверить файл: '.$relative;continue;}
            $byHash[$hash][]=$relative;
        }
        foreach ($byHash as $hash=>$items) if (count($items)>1)
            $duplicates[]=['sha256'=>$hash,'bytes'=>$inventory[$items[0]]['bytes'],'files'=>$items];
    }
    return $scan+['files'=>count($inventory),'bytes'=>$bytes,'referenced'=>$used,'candidates'=>$candidates,'duplicates'=>$duplicates];
}
function sps_usage_assert_movable_inside(PDO $db,string $site,array $paths): array {
    cms_file_record_transaction($db);$trails=[];$selected=[];$files=[];
    foreach($paths as $path) {
        $relative=sps_usage_relative($site,$path);$row=cms_media_record_by_path($db,$relative);
        if (!$row||$row['node_id']==='') throw new DomainException('Media resource unavailable.');
        if ($row['kind']==='folder'&&in_array($relative,['editor/page','editor/jobs','editor/scientific','editor/events'],true)||
            ($row['kind']==='folder'&&!str_contains($relative,'/')&&cms_media_record_controlled_root($relative)))
            throw new DomainException('System media folder cannot be removed.');
        $trails[]=cms_media_record_lineage($db,$row['node_id']);$selected[]=$row;
    }
    cms_file_tree_assert_selection($trails);
    foreach($selected as $row) foreach(cms_workspace_tree_rows($db,CMS_MEDIA_WORKSPACE,$row['node_id']) as $n)
        if ($n['kind']==='file') $files[]=cms_media_record_address($n+['workspace_id'=>CMS_MEDIA_WORKSPACE]);
    $scan=sps_usage_references_snapshot($site,$files,false,$db);
    if ($scan['errors']) throw new RuntimeException('Проверка связей не завершена. Удаление отменено.');
    foreach($scan['references'] as $relative=>$sources) if ($sources) throw new DomainException('Файл используется: '.$relative.' ('.$sources[0].').');
    return $selected;
}
function sps_usage_assert_movable(string $site,array $paths): void {
    if (!cms_media_database($site)) throw new DomainException('Media database unavailable.');
    cms_media_snapshot($site,static fn(PDO $db)=>sps_usage_assert_movable_inside($db,$site,$paths));
}
