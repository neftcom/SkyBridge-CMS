<?php
require_once __DIR__.'/translations.php';

// Empty translations mean fallback to the original, not a second record.
// Localized text is always plain authored text, never an executable field.
function cms_text_versions($input,int $maxBytes): array {
    if (!is_array($input)) throw new InvalidArgumentException('Invalid translations.');
    $out=[];
    foreach($input as $locale=>$value) {
        $locale=cms_language($locale);
        $value=cms_plain_text($value,$maxBytes,true);
        if ($value!=='') $out[$locale]=$value;
    }
    ksort($out,SORT_STRING);return $out;
}
function cms_text_versions_read(string $raw,int $maxBytes): array {
    return cms_text_versions(json_decode($raw,true,32,JSON_THROW_ON_ERROR),$maxBytes);
}
function cms_text_versions_encode($input,int $maxBytes): string {
    return json_encode((object)cms_text_versions($input,$maxBytes),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}
function cms_text_version_edit(string $raw,string $locale,$value,int $maxBytes): string {
    $values=cms_text_versions_read($raw,$maxBytes);
    $values[cms_language($locale)]=cms_plain_text($value,$maxBytes,true);
    return cms_text_versions_encode($values,$maxBytes);
}
function cms_text_version(string $original,string $raw,string $locale,int $maxBytes): string {
    return cms_text_versions_read($raw,$maxBytes)[cms_language($locale)]??$original;
}
// SQL consumers use a bound path, never a request-supplied SQL identifier.
function cms_text_locale_path(string $locale): string {return '$."'.cms_language($locale).'"';}
