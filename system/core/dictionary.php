<?php
// Only deployment-owned JSON data; no application or database dependencies.
const CMS_LOCALE_IDS=['ru','en','de','fr','it','be'];
function cms_dictionary_read(string $path): array {
    if (!is_file($path)||is_link($path)||realpath($path)!==$path) throw new RuntimeException('Locale file unavailable.');
    $raw=@file_get_contents($path);
    if ($raw===false) throw new RuntimeException('Locale file unreadable.');
    $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($data)||($data&&array_is_list($data))) throw new RuntimeException('Invalid locale dictionary.');
    return $data;
}
function cms_dictionary_expand(array $data,?array $shared=null): array {
    $rows=[];$aliases=[];
    foreach($data as $key=>$row) {
        if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_.-]*$/D',$key)) throw new RuntimeException('Invalid locale key.');
        if (is_string($row)) {$aliases[$key]=$row;continue;}
        if (!is_array($row)||!array_is_list($row)||!in_array(count($row),[1,count(CMS_LOCALE_IDS)],true)) throw new RuntimeException('Invalid locale row.');
        foreach($row as $text) if (!is_string($text)||$text==='') throw new RuntimeException('Invalid locale text.');
        $rows[$key]=array_combine(CMS_LOCALE_IDS,count($row)===1?array_fill(0,count(CMS_LOCALE_IDS),$row[0]):$row);
    }
    $target=$shared??$rows;
    foreach($aliases as $key=>$ref) {
        if (!isset($target[$ref])) throw new RuntimeException('Unknown locale reference.');
        $rows[$key]=$target[$ref];
    }
    return $rows;
}
function cms_core_dictionary(): array {
    static $dictionary=null;
    return $dictionary??=cms_dictionary_expand(cms_dictionary_read(__DIR__.'/locales.json'));
}
function cms_dictionary_lookup(array $dictionary,string $key,string $locale,string $fallback=''): string {
    $row=$dictionary[$key]??[];
    if (is_array($row)) foreach ([$locale,'ru','en'] as $lang)
        if (is_string($row[$lang]??null)&&$row[$lang]!=='') return $row[$lang];
    return $fallback!==''?$fallback:$key;
}
