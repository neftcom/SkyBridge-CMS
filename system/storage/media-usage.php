<?php
require_once dirname(__DIR__).'/core/module-store.php';
require_once __DIR__.'/paths.php';
require_once __DIR__.'/media-access.php';
require_once __DIR__.'/media-aliases.php';

// Inventory is advisory. Never infer deletion safety from public visibility:
// hidden records, history, drafts and legacy aliases also own their files.
function sps_usage_relative(string $site,string $path): string {
    $root=sps_data_path('media',$site);
    if (!str_starts_with($path,$root.'/') || is_link($path) || realpath($path)!==$path)
        throw new RuntimeException('Недопустимый объект файлов сайта.');
    return substr($path,strlen($root)+1);
}
function sps_usage_tree(string $root): iterable {
    if (!is_dir($root) || is_link($root) || realpath($root)!==$root)
        throw new RuntimeException('Недоступен каталог: '.basename($root));
    foreach (new FilesystemIterator($root,FilesystemIterator::SKIP_DOTS) as $entry) {
        if ($entry->isLink()) throw new RuntimeException('Символическая ссылка в каталоге: '.basename($root));
        if ($entry->isDir()) yield from sps_usage_tree($entry->getPathname());
        elseif ($entry->isFile()) yield $entry->getPathname();
        else throw new RuntimeException('Неизвестный тип объекта: '.basename($root));
    }
}
function sps_usage_inventory(string $site): array {
    $root=sps_data_path('media',$site);$files=[];
    foreach (sps_usage_tree($root) as $path) {
        $relative=sps_usage_relative($site,$path);
        // Service markers are not editable files or cleanup candidates.
        if (preg_match('~(?:^|/)\.|\.lock$~',$relative)) continue;
        $bytes=cms_record_size($path);
        if ($bytes===false) throw new RuntimeException('Не удалось прочитать размер файла.');
        $files[$relative]=['bytes'=>$bytes,'path'=>$path];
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
    yield from cms_store_paths($site);
    foreach (['pages','navigation'] as $relative) {
        $dir=sps_data_path($relative,$site);
        if (!is_dir($dir)) continue;
        foreach(sps_usage_tree($dir) as $file)
            if (preg_match('/\.(?:dat|json|txt|html?|ini)$/iD',$file)) yield $file;
    }
    $config=sps_data_path('config/config.dat',$site);
    if (cms_record_is_file($config)) yield $config;
    // Literal references in deployed templates and modules are also protected.
    foreach (['templates','modules'] as $relative) {
        $dir=$site.'/'.$relative;
        if (!is_dir($dir)) continue;
        foreach(sps_usage_tree($dir) as $file)
            if (preg_match('/\.(?:php|dat|json|ini|html?|js|css)$/iD',$file)) yield $file;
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
        $relative=sps_media_ref_path($url);
        if ($relative==='') continue;
        try {
            $target=sps_media_alias_target($site,$relative);
            $path=sps_data_path('media/'.$target,$site);
            if (!cms_record_is_file($path) || realpath($path)!==$path) $missing[$relative]=true;
        } catch(Throwable $error) {$missing[$relative]=true;}
    }
    return array_keys($missing);
}
function sps_usage_references(string $site,array $relatives,bool $checkMissing=false): array {
    $refs=array_fill_keys(array_unique($relatives),[]);$errors=[];$missing=[];$total=0;
    if (!$refs && !$checkMissing) return ['references'=>$refs,'errors'=>$errors,'missing'=>$missing];
    try {
        require_once dirname(__DIR__).'/core/media-references.php';
        foreach(cms_media_usage_sources($site,array_keys($refs)) as $relative=>$sources) $refs[$relative]=array_merge($refs[$relative],$sources);
        foreach (sps_usage_sources($site) as $file) {
            $label=substr($file,strlen($site)+1);
            $size=cms_record_size($file);
            if ($size===false || $size>16*1024*1024 || $total+$size>256*1024*1024) {
                $errors[]='Не проверен источник: '.$label;continue;
            }
            $raw=cms_record_contents($file);
            if ($raw===false) {$errors[]='Не прочитан источник: '.$label;continue;}
            $total+=$size;
            if (preg_match('~^data/modules/([^/]+)/trash/([a-f0-9]{32})\.json$~D',$label,$match)) {
                require_once dirname(__DIR__).'/content-trash.php';
                $record=sps_content_trash_decode($match[1],$match[2],$raw);
                $text=sps_usage_text($record['row']);
                foreach ($record['files'] as $body) $text.="\n".sps_usage_text($body);
            } else $text=sps_usage_text($raw);
            if ($checkMissing && str_starts_with($label,'data/')) {
                foreach(sps_usage_missing_links($site,$text) as $relative) {
                    $missing[$relative][$label]=true;
                }
            }
            foreach ($refs as $relative=>&$sources) {
                if (str_contains($text,'files/'.$relative) || str_contains($text,'media/'.$relative)
                    || (str_contains($relative,'/') && str_contains($text,$relative))) $sources[]=$label;
            }
            unset($sources);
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
            $hash=hash_file('sha256',$inventory[$relative]['path']);
            if ($hash===false) {$scan['errors'][]='Не удалось проверить файл: '.$relative;continue;}
            $byHash[$hash][]=$relative;
        }
        foreach ($byHash as $hash=>$items) if (count($items)>1)
            $duplicates[]=['sha256'=>$hash,'bytes'=>$inventory[$items[0]]['bytes'],'files'=>$items];
    }
    return $scan+['files'=>count($inventory),'bytes'=>$bytes,'referenced'=>$used,'candidates'=>$candidates,'duplicates'=>$duplicates];
}
function sps_usage_assert_movable(string $site,array $paths): void {
    $files=[];$seen=[];
    $reserved=['news','jobs','scientific','events','documents','experts','gratitude','advantages','article','patent','editor',
        'editor/page','editor/jobs','editor/scientific','editor/events'];
    foreach ($paths as $path) {
        $relative=sps_usage_relative($site,$path);
        if (isset($seen[$relative])) throw new RuntimeException('Повтор выбранного объекта.');
        $seen[$relative]=true;
        if (is_dir($path)) {
            if (in_array($relative,$reserved,true))
                throw new RuntimeException('Системную папку нельзя перемещать: '.$relative);
            $files[]=$relative;
            foreach(sps_usage_tree($path) as $child) {
                $name=sps_usage_relative($site,$child);
                if (preg_match('~(?:^|/)\.|\.lock$~',$name)) throw new RuntimeException('Папка содержит служебный файл.');
                $files[]=$name;
            }
        } elseif (cms_record_is_file($path)) $files[]=$relative;
        else throw new RuntimeException('Неизвестный объект.');
    }
    foreach ($seen as $relative=>$unused) foreach ($seen as $other=>$unused2)
        if ($relative!==$other && str_starts_with($other,$relative.'/')) throw new RuntimeException('Выбраны и папка, и ее содержимое.');
    $scan=sps_usage_references($site,$files);
    if ($scan['errors']) throw new RuntimeException('Проверка связей не завершена. Перемещение отменено.');
    foreach($scan['references'] as $relative=>$sources) if ($sources)
        throw new RuntimeException('Файл используется: '.$relative.' ('.$sources[0].'). Сначала измените ссылку.');
}
