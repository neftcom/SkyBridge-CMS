<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/localized-text.php';
$n=0;
function i18n_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Text version check '.($n+1));++$n;}
$raw=cms_text_versions_encode(['ru'=>' Исходник ','de'=>'Deutsch','en'=>'English','fr'=>'','it'=>' Italiano ','be'=>'Беларуская'],4096);
i18n_check($raw==='{"be":"Беларуская","de":"Deutsch","en":"English","it":"Italiano","ru":"Исходник"}');
foreach(['de'=>'Deutsch','en'=>'English','it'=>'Italiano','ru'=>'Исходник','be'=>'Беларуская','fr'=>'Original'] as $lang=>$expected)
    i18n_check(cms_text_version('Original',$raw,$lang,4096)===$expected);
$next=cms_text_version_edit($raw,'fr','Français',4096);
i18n_check(cms_text_version('Original',$next,'fr',4096)==='Français');
i18n_check(cms_text_version('Original',$next,'de',4096)==='Deutsch');
$next=cms_text_version_edit($next,'de','  ',4096);
i18n_check(cms_text_version('Original',$next,'de',4096)==='Original');
i18n_check(cms_text_version('Original',$next,'fr',4096)==='Français');
i18n_check(cms_text_versions_encode([],10)==='{}');
i18n_check(cms_text_locale_path('be')==='$."be"');
i18n_check(cms_text_version('Original','{}','en',10)==='Original');
i18n_check(cms_text_locale_path('pt-br')==='$."pt-br"');
i18n_check(cms_text_version('Original',cms_text_versions_encode(['pt-br'=>'Texto','fil'=>'Text'],32),'pt-br',32)==='Texto');
foreach([null,'bad',['en'=>[]],['en-a'=>'text'],['en'=>"bad\0text"],['en'=>str_repeat('x',11)],['en'=>"\xff"],['en'=>123],['en'=>true],[0=>'text']] as $bad) {
    try {cms_text_versions($bad,10);throw new LogicException('Invalid translation accepted.');}
    catch(InvalidArgumentException $e) {i18n_check(true);}
}
echo "PASS: $n localized text checks.\n";
