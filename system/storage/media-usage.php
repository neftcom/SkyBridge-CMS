<?php
require_once dirname(__DIR__).'/core/record-inventory.php';
require_once dirname(__DIR__).'/core/media-references.php';
require_once __DIR__.'/paths.php';
require_once __DIR__.'/media-access.php';
require_once __DIR__.'/media-location.php';
require_once __DIR__.'/reference-matcher.php';
require_once __DIR__.'/record-io.php';

// Inventory is advisory. Never infer deletion safety from public visibility:
// hidden records, history, drafts and legacy aliases also own their files.
function sps_usage_relative(string $site,string $path): string {
    if (cms_file_disk_kind($path)===null) throw new RuntimeException('Недопустимый объект файлов сайта.');
    try {return cms_media_relative_path($path,$site);}
    catch(InvalidArgumentException $e) {throw new RuntimeException('Недопустимый объект файлов сайта.',0,$e);}
}
function sps_usage_inventory(string $site): array {
    $root=sps_data_path('media',$site);$files=[];
    foreach(cms_file_disk_walk($root) as $entry) {
        if ($entry['kind']!=='file') continue;
        $path=$entry['node_id'];$relative=sps_usage_relative($site,$path);
        // Service markers are not editable files or cleanup candidates.
        if (preg_match('~(?:^|/)\.|\.lock$~',$relative)) continue;
        $files[$relative]=['bytes'=>$entry['bytes'],'path'=>$path];
    }
    ksort($files,SORT_STRING);return $files;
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
function sps_usage_missing_links(string $site,string $text): array {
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
        try {
            $target=$relative;
            $path=cms_media_existing($target,$site);
            if ($path===null) $missing[$relative]=true;
        } catch(Throwable $error) {$missing[$relative]=true;}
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
        return cms_transaction($db,static fn(PDO $db)=>sps_usage_references_snapshot($site,$relatives,$checkMissing,$db));
    } catch(Throwable $error) {
        return ['references'=>array_fill_keys(array_unique($relatives),[]),'errors'=>['Проверка источников не завершена: '.$error->getMessage()],'missing'=>[]];
    }
}
function sps_usage_references_snapshot(string $site,array $relatives,bool $checkMissing,?PDO $db): array {
    if ($db!==null&&!$db->inTransaction()) throw new LogicException('Media inventory snapshot required.');
    $refs=array_fill_keys(array_unique($relatives),[]);$errors=[];$missing=[];$total=0;
    if (!$refs && !$checkMissing) return ['references'=>$refs,'errors'=>$errors,'missing'=>$missing];
    try {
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
                foreach(sps_usage_missing_links($site,$text) as $relative) $missing[$relative][$label]=true;
            }
            foreach($matcher->matches($text) as $relative=>$_) $refs[$relative][]=$label;
        }
    } catch(Throwable $error) {$errors[]='Проверка источников не завершена: '.$error->getMessage();}
    foreach($missing as &$sources) $sources=array_keys($sources);
    unset($sources);ksort($missing,SORT_STRING);
    return ['references'=>$refs,'errors'=>$errors,'missing'=>$missing];
}
function sps_usage_report(string $site): array {
    $inventory=sps_usage_inventory($site);
    $scan=sps_usage_references($site,array_keys($inventory),true);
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
                $receipt=cms_file_measure_regular($inventory[$relative]['path']);
                if ($receipt['bytes']!==$inventory[$relative]['bytes']) throw new RuntimeException('File changed.');
                $hash=$receipt['sha256'];
            } catch(RuntimeException $e) {$scan['errors'][]='Не удалось проверить файл: '.$relative;continue;}
            $byHash[$hash][]=$relative;
        }
        foreach ($byHash as $hash=>$items) if (count($items)>1)
            $duplicates[]=['sha256'=>$hash,'bytes'=>$inventory[$items[0]]['bytes'],'files'=>$items];
    }
    return $scan+['files'=>count($inventory),'bytes'=>$bytes,'referenced'=>$used,'candidates'=>$candidates,'duplicates'=>$duplicates];
}
function sps_usage_assert_movable(string $site,array $paths): void {
    $files=[];$trails=[];$root=sps_data_path('media',$site);
    $reserved=['news','jobs','scientific','events','documents','experts','gratitude','advantages','article','patent','editor',
        'editor/page','editor/jobs','editor/scientific','editor/events'];
    foreach($paths as $path) {
        $relative=sps_usage_relative($site,$path);
        $trail=cms_file_disk_lineage($root,$path);
        if ($trail===null) throw new RuntimeException('Недопустимый объект файлов сайта.');
        $trails[]=$trail;
        if ($trail[array_key_last($trail)]['kind']==='folder'&&in_array($relative,$reserved,true))
            throw new RuntimeException('Системную папку нельзя перемещать: '.$relative);
    }
    try {cms_file_tree_assert_selection($trails);}
    catch(DomainException $e) {throw new RuntimeException('Выбраны повторяющиеся или вложенные объекты.',0,$e);}
    // Include empty folders and service directories, not only file leaves.
    foreach($paths as $path) foreach(cms_file_disk_walk($path) as $entry) {
        $name=sps_usage_relative($site,$entry['node_id']);
        if (preg_match('~(?:^|/)\\.|\\.lock$~',$name)) throw new RuntimeException('Папка содержит служебный файл.');
        $files[]=$name;
    }
    $scan=sps_usage_references($site,$files);
    if ($scan['errors']) throw new RuntimeException('Проверка связей не завершена. Перемещение отменено.');
    foreach($scan['references'] as $relative=>$sources) if ($sources)
        throw new RuntimeException('Файл используется: '.$relative.' ('.$sources[0].'). Сначала измените ссылку.');
}
