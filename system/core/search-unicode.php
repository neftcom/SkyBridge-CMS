<?php
// SPDX-License-Identifier: MIT
// Canonical caseless search. Keep authored bytes and durable identities intact.
function cms_search_unicode_require(): void {
    if(!function_exists('mb_convert_case')||!class_exists('Normalizer'))
        throw new RuntimeException('Unicode search requires PHP mbstring and intl.');
}
function cms_search_unicode_fold(string $text): string {
    cms_search_unicode_require();
    if(!preg_match('//u',$text)) throw new InvalidArgumentException('Invalid UTF-8 search text.');
    if(!preg_match('/[\x80-\xff]/',$text)) return strtolower($text);
    $n=Normalizer::normalize($text,Normalizer::FORM_D);
    if($n===false) throw new RuntimeException('Unicode normalization failed.');
    $n=Normalizer::normalize(mb_convert_case($n,MB_CASE_FOLD,'UTF-8'),Normalizer::FORM_C);
    if($n===false) throw new RuntimeException('Unicode normalization failed.');
    // Existing Russian search equivalence; do not strip other accents/marks.
    return str_replace('ё','е',$n);
}
// Version derived indexes, including the Unicode data providers. Different
// workers must not silently use incompatible persisted postings.
function cms_search_index_revision(): string {
    cms_search_unicode_require();
    return 'v:'.hash('sha256','canonical-casefold-nfc-yo-marks-1|'.PHP_VERSION_ID.'|'.INTL_ICU_VERSION.'|'.PCRE_VERSION);
}
// strpos returns a byte offset in the folded string, not in the source.
// Stream complete grapheme clusters in bounded batches; refine only the
// batch containing the match. No per-byte mapping array for long PDFs.
function cms_search_original_offset(string $source,int $at): int {
    if($at<0) throw new InvalidArgumentException('Invalid folded offset.');
    if($at===0||$source==='') return 0;
    if(!preg_match('/[\x80-\xff]/',$source)) return min($at,strlen($source));
    $original=0;$folded=0;$length=strlen($source);
    while($original<$length) {
        if(preg_match('/\G(?:\X){1,256}/u',$source,$m,0,$original)!==1)
            throw new RuntimeException('Unicode excerpt mapping failed.');
        $part=$m[0];$width=strlen(cms_search_unicode_fold($part));
        if($at<$folded+$width) {
            $local=0;
            while($local<strlen($part)) {
                if(preg_match('/\G\X/u',$part,$g,0,$local)!==1)
                    throw new RuntimeException('Unicode excerpt mapping failed.');
                $n=strlen(cms_search_unicode_fold($g[0]));
                if($at<$folded+$n) return $original+$local;
                $folded+=$n;$local+=strlen($g[0]);
            }
            throw new LogicException('Inconsistent folded excerpt mapping.');
        }
        $folded+=$width;$original+=strlen($part);
    }
    return $length;
}
