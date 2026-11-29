<?php
// Positional interface catalog. No database, session or application bootstrap.
const CMS_LOCALE_DIR=__DIR__.'/locales';
const CMS_LOCALE_IDS=['ru','en','de','fr','it','be'];
// This is the existing storage-language contract, not the list of UI files.
// Additional UI languages do not silently change a persisted SQL enum.
const CMS_DATA_LOCALES=CMS_LOCALE_IDS;
function cms_locale_code($lang): bool {
    return is_string($lang)&&preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D',$lang)===1;
}
function cms_locale_index(string $dir): array {
    static $cache=[];
    if (isset($cache[$dir])) return $cache[$dir];
    $path=$dir.'/ids.json';
    if (!is_file($path)||is_link($path)||realpath($path)!==$path) throw new RuntimeException('Locale index unavailable.');
    $raw=@file_get_contents($path);
    if ($raw===false) throw new RuntimeException('Locale index unreadable.');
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
    return $cache[$dir]=['ids'=>$data,'count'=>$max];
}
function cms_locale_rows(string $dir,string $lang): array {
    static $cache=[];
    if (!cms_locale_code($lang)) throw new InvalidArgumentException('Invalid locale code.');
    $key=$dir.'/'.$lang;
    if (isset($cache[$key])) return $cache[$key];
    $path=$key.'.txt';
    if (!is_file($path)||is_link($path)||realpath($path)!==$path) throw new RuntimeException('Locale file unavailable.');
    $raw=@file_get_contents($path);$count=cms_locale_index($dir)['count'];
    if ($raw===false||($raw!==''&&!str_ends_with($raw,"\n"))||!preg_match('//u',$raw)
        ||str_starts_with($raw,"\xef\xbb\xbf")||preg_match('/[\x00-\x09\x0b-\x1f\x7f]/',$raw))
        throw new RuntimeException('Invalid locale file.');
    $rows=$raw===''?[]:explode("\n",substr($raw,0,-1));
    if (count($rows)!==$count||($dir===CMS_LOCALE_DIR&&(($rows[0]??'')===''||($rows[1]??'')==='')))
        throw new RuntimeException('Locale row count or metadata mismatch.');
    // Preserve empty rows, spaces and original UTF-8 bytes; index 0 is row 1.
    return $cache[$key]=$rows;
}
function cms_locale_names(): array {
    static $names=null;
    if ($names!==null) return $names;
    $names=[];
    // Only the two metadata lines are read to discover available languages.
    foreach(glob(CMS_LOCALE_DIR.'/*.txt')?:[] as $path) {
        $lang=basename($path,'.txt');
        if (!cms_locale_code($lang)||is_link($path)||realpath($path)!==$path||!is_file($path)) continue;
        $fp=@fopen($path,'rb');if (!$fp) continue;
        try {$native=fgets($fp);$english=fgets($fp);} finally {fclose($fp);}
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
    if ($id<0&&$dir!==CMS_LOCALE_DIR) return cms_position_text(CMS_LOCALE_DIR,-$id,$lang,$fallback);
    if ($id>0) foreach(array_unique([$lang,'ru','en']) as $language) {
        try {$text=cms_locale_rows($dir,$language)[$id-1]??'';} catch(RuntimeException|JsonException|InvalidArgumentException) {continue;}
        if ($text!=='') return $text;
    }
    return $fallback;
}
function cms_core_text(int|string $key,string $lang,string $fallback=''): string {
    return cms_position_text(CMS_LOCALE_DIR,cms_locale_slot(CMS_LOCALE_DIR,$key),$lang,$fallback!==''?$fallback:(string)$key);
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
    if (is_array($row)) foreach ([$locale,'ru','en'] as $lang)
        if (is_string($row[$lang]??null)&&$row[$lang]!=='') return $row[$lang];
    return $fallback!==''?$fallback:$key;
}
