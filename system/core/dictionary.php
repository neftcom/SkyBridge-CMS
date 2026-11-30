<?php
// Positional interface catalog. No database, session or application bootstrap.
define('CMS_LOCALE_DIR',dirname(__DIR__).'/locales');
const CMS_LOCALE_IDS=['ru','en','de','fr','it','be'];
// Built-in locale order and safe fallback if a catalog is absent.
// Data language codes use the same syntax as discovered catalogs.
const CMS_DATA_LOCALES=CMS_LOCALE_IDS;
const CMS_LOCALE_PATTERN='[a-z]{2,3}(?:-[a-z0-9]{2,8})*';
function cms_locale_code($lang): bool {
    return is_string($lang)&&preg_match('/^'.CMS_LOCALE_PATTERN.'$/D',$lang)===1;
}
// Regional variants inherit the closest available parent before defaults.
function cms_locale_fallback_chain(string $lang): array {
    $out=[];
    if (cms_locale_code($lang)) while ($lang!=='') {
        $out[]=$lang;$at=strrpos($lang,'-');
        $lang=$at===false?'':substr($lang,0,$at);
    }
    return array_values(array_unique([...$out,'ru','en']));
}
function cms_locale_file(string $path): bool {
    return is_file($path)&&!is_link($path)&&realpath($path)===$path;
}
// Source and deployment share the same logical positional dictionary. Gzip
// is only a lossless storage encoding of read-only shipped catalogs.
function cms_locale_packable(string $relative): bool {
    return preg_match('~^(?:system/locales|(?:system/core|modules)/[a-z0-9]+(?:[._-][a-z0-9]+)*/locales)/(?:ids\.json|'.CMS_LOCALE_PATTERN.'\.txt)$~D',$relative)===1;
}
function cms_locale_storage_path(string $path): ?string {
    $root=dirname(__DIR__,2).'/';
    if (!str_starts_with($path,$root)||!cms_locale_packable(substr($path,strlen($root))))
        return cms_locale_file($path)?$path:null;
    $packed=$path.'.gz';
    $plainExists=file_exists($path)||is_link($path);$packedExists=file_exists($packed)||is_link($packed);
    if ($plainExists===$packedExists) return null; // absent or ambiguous, never fallback to a second copy
    $file=$packedExists?$packed:$path;
    return cms_locale_file($file)?$file:null;
}
function cms_locale_read(string $path): string {
    $file=cms_locale_storage_path($path);
    if ($file===null) throw new RuntimeException('Locale file unavailable or ambiguous.');
    $raw=@file_get_contents($file);
    if ($raw===false) throw new RuntimeException('Locale file unreadable.');
    if ($file!==$path) {
        $decoder=inflate_init(ZLIB_ENCODING_GZIP);$decoded=@inflate_add($decoder,$raw,ZLIB_FINISH);
        if ($decoded===false||inflate_get_status($decoder)!==ZLIB_STREAM_END||inflate_get_read_len($decoder)!==strlen($raw))
            throw new RuntimeException('Invalid packed locale file.');
        $raw=$decoded;
    }
    return $raw;
}
function cms_locale_index(string $dir): array {
    static $cache=[];
    if (isset($cache[$dir])) return $cache[$dir];
    return $cache[$dir]=cms_locale_index_decode(cms_locale_read($dir.'/ids.json'),$dir);
}
function cms_locale_index_decode(string $raw,string $dir): array {
    $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($data)||($data&&array_is_list($data))) throw new RuntimeException('Invalid locale index.');
    $max=0;
    foreach($data as $key=>$id) {
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_.-]*$/D',$key)||!is_int($id)||$id===0
            ||($id<0&&($dir===CMS_LOCALE_DIR||$id < -cms_locale_index(CMS_LOCALE_DIR)['count'])))
            throw new RuntimeException('Invalid locale identifier.');
        $max=max($max,$id);
    }
    if ($dir===CMS_LOCALE_DIR&&(($data['language_native']??null)!==1||($data['language_english']??null)!==2))
        throw new RuntimeException('Invalid locale metadata.');
    return ['ids'=>$data,'count'=>$max];
}
function cms_locale_rows(string $dir,string $lang): array {
    static $cache=[];
    if (!cms_locale_code($lang)) throw new InvalidArgumentException('Invalid locale code.');
    $key=$dir.'/'.$lang;
    if (isset($cache[$key])) return $cache[$key];
    return $cache[$key]=cms_locale_rows_decode(cms_locale_read($key.'.txt'),cms_locale_index($dir)['count'],$dir===CMS_LOCALE_DIR);
}
function cms_locale_rows_decode(string $raw,int $count,bool $core=false): array {
    if (($raw!==''&&!str_ends_with($raw,"\n"))||!preg_match('//u',$raw)
        ||str_starts_with($raw,"\xef\xbb\xbf")||preg_match('/[\x00-\x09\x0b-\x1f\x7f]/',$raw))
        throw new RuntimeException('Invalid locale file.');
    $rows=$raw===''?[]:explode("\n",substr($raw,0,-1));
    if (count($rows)!==$count||($core&&(($rows[0]??'')===''||($rows[1]??'')==='')))
        throw new RuntimeException('Locale row count or metadata mismatch.');
    // Preserve empty rows, spaces and original UTF-8 bytes; index 0 is row 1.
    return $rows;
}
// Match an HTTP language range against installed catalogs, preferring the
// most specific available tag before its parent. Zero weight excludes a range.
function cms_accept_language(array $languages,$header): ?string {
    if (!is_string($header)) return null;
    $ranges=[];
    foreach(explode(',',$header) as $part) {
        if (!preg_match('/^\s*('.CMS_LOCALE_PATTERN.')(?:\s*;\s*q=(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?\s*$/iD',$part,$m)) continue;
        $tag=strtolower($m[1]);$q=isset($m[2])?(float)$m[2]:1.0;
        // For duplicate declarations a refusal wins, regardless of order.
        $ranges[$tag]=isset($ranges[$tag])?($ranges[$tag]===0.0||$q===0.0?0.0:max($ranges[$tag],$q)):$q;
    }
    $best=null;$weight=0.0;
    foreach($ranges as $tag=>$q) {
        if ($q<=$weight) continue;
        while ($tag!=='') {
            if (isset($languages[$tag])) {
                // The closest explicit range of the actual available catalog
                // decides exclusion, not the unavailable requested variant.
                $probe=$tag;
                while ($probe!==''&&!isset($ranges[$probe])) {
                    $pos=strrpos($probe,'-');$probe=$pos===false?'':substr($probe,0,$pos);
                }
                if ($probe===''||$ranges[$probe]>0) {$best=$tag;$weight=$q;break;}
            }
            $pos=strrpos($tag,'-');$tag=$pos===false?'':substr($tag,0,$pos);
        }
    }
    return $best;
}
function cms_locale_names(): array {
    static $names=null;
    if ($names!==null) return $names;
    $names=[];
    // Read only two metadata lines for text catalogs. Packed catalogs are
    // decoded in memory and checked by zlib; no extraction or write occurs.
    $paths=array_merge(glob(CMS_LOCALE_DIR.'/*.txt')?:[],glob(CMS_LOCALE_DIR.'/*.txt.gz')?:[]);
    foreach(array_unique(array_map(static fn($p)=>str_ends_with($p,'.gz')?substr($p,0,-3):$p,$paths)) as $path) {
        $lang=basename($path,'.txt');
        if (!cms_locale_code($lang)||($file=cms_locale_storage_path($path))===null) continue;
        if ($file!==$path) {
            try {$parts=explode("\n",cms_locale_read($path),3);} catch(RuntimeException $e) {continue;}
            if (count($parts)!==3) continue;
            [$native,$english]=[$parts[0]."\n",$parts[1]."\n"];
        } else {
            $fp=@fopen($path,'rb');if (!$fp) continue;
            try {$native=fgets($fp);$english=fgets($fp);} finally {fclose($fp);}
        }
        if (!is_string($native)||!is_string($english)||!str_ends_with($native,"\n")||!str_ends_with($english,"\n")) continue;
        $row=[substr($native,0,-1),substr($english,0,-1)];
        if ($row[0]===''||$row[1]===''||!preg_match('//u',implode($row))||preg_match('/[\x00-\x1f\x7f]/',implode($row))
            ||str_starts_with($row[0],"\xef\xbb\xbf")) continue;
        $names[$lang]=$row;
    }
    // Preserve the established language order; new UI languages follow it.
    $out=[];foreach(CMS_DATA_LOCALES as $lang) if (isset($names[$lang])) {$out[$lang]=$names[$lang];unset($names[$lang]);}
    ksort($names,SORT_STRING);return $names=$out+$names;
}
function cms_locale_slot(string $dir,int|string $key): int {
    if (is_int($key)) return $key;
    if (preg_match('/^([jm])([0-9]{4,})$/D',$key,$m)) {
        $digits=ltrim($m[2],'0');
        if ($digits===''||strlen($digits)>strlen((string)PHP_INT_MAX)) return 0;
        $id=(int)$digits;
        if ((string)$id!==$digits) return 0;
        if ($m[1]==='j') return $dir===CMS_LOCALE_DIR?$id:-$id;
        return $dir===CMS_LOCALE_DIR?0:$id;
    }
    // Semantic keys used by route and manifest catalogs map to positions.
    return cms_locale_index($dir)['ids'][$key]??0;
}
function cms_position_text(string $dir,int $id,string $lang,string $fallback=''): string {
    static $unavailable=[];
    if ($id<0) {
        if ($dir===CMS_LOCALE_DIR||$id===PHP_INT_MIN) return $fallback;
        $dir=CMS_LOCALE_DIR;$id=-$id;
    }
    if ($id>0) foreach(cms_locale_fallback_chain($lang) as $language) {
        $file=$dir.'/'.$language;
        if (isset($unavailable[$file])) continue;
        try {$text=cms_locale_rows($dir,$language)[$id-1]??'';}
        catch(RuntimeException|JsonException|InvalidArgumentException) {$unavailable[$file]=true;continue;}
        if ($text!=='') return $text;
    }
    return $fallback;
}
// All UI lookup paths share namespace resolution, validation and fallback.
// A null directory means a missing module, not an arbitrary filesystem path.
function cms_locale_text(?string $dir,int|string $key,string $lang,string $fallback=''): string {
    $missing=$fallback!==''?$fallback:(string)$key;
    if (is_string($key)&&preg_match('/^j[0-9]{4,}$/D',$key)) $dir=CMS_LOCALE_DIR;
    try {
        if ($dir!==null&&($id=cms_locale_slot($dir,$key))!==0) return cms_position_text($dir,$id,$lang,$missing);
        if ($dir!==CMS_LOCALE_DIR&&is_string($key)&&!($fallback!==''&&($key==='title'||$key==='description'||str_starts_with($key,'technical.'))))
            return cms_position_text(CMS_LOCALE_DIR,cms_locale_slot(CMS_LOCALE_DIR,$key),$lang,$missing);
    } catch(RuntimeException|JsonException|InvalidArgumentException) {
        // A broken local index must not silently select an unrelated core key.
    }
    return $missing;
}
function cms_core_text(int|string $key,string $lang,string $fallback=''): string {
    return cms_locale_text(CMS_LOCALE_DIR,$key,$lang,$fallback);
}
// Explicit inspection of the complete catalog. Ordinary UI lookups do not
// construct this multi-language representation.
function cms_position_dictionary(string $dir): array {
    $out=[];
    foreach(cms_locale_index($dir)['ids'] as $key=>$id)
        foreach(array_keys(cms_locale_names()) as $lang)
            $out[$key][$lang]=cms_position_text($dir,$id,$lang);
    return $out;
}
function cms_core_dictionary(): array {return cms_position_dictionary(CMS_LOCALE_DIR);}
// Other data domains (e.g. editable AI prompts) still have keyed language maps.
function cms_dictionary_lookup(array $dictionary,string $key,string $locale,string $fallback=''): string {
    $row=$dictionary[$key]??[];
    if (is_array($row)) foreach (cms_locale_fallback_chain($locale) as $lang)
        if (is_string($row[$lang]??null)&&$row[$lang]!=='') return $row[$lang];
    return $fallback!==''?$fallback:$key;
}
