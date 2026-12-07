<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/search-text.php';
function unicode_check(bool $ok,string $label): void {
    if(!$ok) throw new LogicException($label);
}
if(!function_exists('mb_convert_case')||!class_exists('Normalizer')) {
    try {sps_search_fold('Straße');throw new LogicException('Incomplete Unicode runtime accepted');}
    catch(RuntimeException $e) {unicode_check(str_contains($e->getMessage(),'mbstring and intl'),'precise missing extension');}
    echo "SEARCH_UNICODE=BLOCKED_RUNTIME_REQUIREMENTS\n";exit(2);
}
$pairs=[
    ['Straße','STRASSE'],['Μάϊος','ΜΆΪΟΣ'],['Σ σ ς','σ σ σ'],
    ["Cafe\u{301}",'CAFÉ'],["Е\u{308}ЛКА",'елка'],
    ['İ',"i\u{307}"],['ﬃ','FFI'],['𐐀','𐐨'],
    ["가",'가'],["क\u{93f}","क\u{93f}"]
];
foreach($pairs as [$a,$b]) {
    unicode_check(sps_search_fold($a)===sps_search_fold($b),'case or canonical equivalent: '.$a);
    unicode_check(sps_search_fold(sps_search_fold($a))===sps_search_fold($a),'idempotence');
    $terms=sps_search_terms($b);$grams=cms_search_index_grams($a);
    unicode_check(!array_diff(cms_search_index_query_grams($terms),$grams),'lossless gram candidates');
}
unicode_check(sps_search_fold('é')!==sps_search_fold('e'),'retain other accents');
unicode_check(sps_search_terms("क\u{93f}")===[sps_search_fold("क\u{93f}")],'combining marks in words');
unicode_check(cms_search_word_spacing(sps_search_fold("क\u{93f} test"))===sps_search_fold("क\u{93f} test"),'phrase marks');
foreach([str_repeat('İ',1300),str_repeat("e\u{301}",1500),str_repeat('ﬃ',1400),str_repeat('𐐀',1200)] as $prefix) {
    $source=$prefix.' UNIQUE_MARK '.str_repeat('z',500);
    $fold=sps_search_fold($source);$at=strpos($fold,'unique_mark');
    unicode_check($at!==false&&cms_search_original_offset($source,$at)===strlen($prefix)+1,'original byte offset');
    $excerpt=sps_search_excerpt_folded($source,$fold,['unique_mark']);
    unicode_check(str_contains($excerpt,'UNIQUE_MARK')&&preg_match('//u',$excerpt)===1,'original UTF-8 excerpt');
}
unicode_check(cms_search_original_offset('Straße',5)===4,'match inside expanding fold maps to original cluster');
unicode_check(str_starts_with(cms_search_index_revision(),'v:')&&strlen(cms_search_index_revision())===66,'revision marker namespace');
try {sps_search_fold("\xff");throw new LogicException('Invalid UTF-8 accepted');}catch(InvalidArgumentException $e){}
foreach([
    ['Prefix Straße — CAFÉ suffix','STRASSE — cafe'."\u{301}"],
    ['Prefix ЕЛКА/𐐀','ёлка/𐐨'],
    ['A long 123.45-code','123.45-code'],
    ['[literal %_]','%_'],
    ['Σ/ς','σ/σ'],
    ['c-00000000000000000000000000000001','C-00000000000000000000000000000001']
] as [$title,$query]) {
    unicode_check(str_contains(cms_search_title_fold($title),cms_search_title_fold($query)),'substring fixture');
    unicode_check(!array_diff(cms_search_title_candidate_grams($query),cms_search_index_grams($title)),'necessary title grams');
}
unicode_check(cms_search_title_candidate_grams('%_')===[],'punctuation-only fallback');
echo "SEARCH_UNICODE=PASS\n";
