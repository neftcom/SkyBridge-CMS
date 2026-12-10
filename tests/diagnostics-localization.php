<?php
// SPDX-License-Identifier: MIT
// Diagnostic presentation checks, no live database, network or model call.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/diagnostics/admin-view.php';
$n=0;
function dl_check(bool $ok,string $label): void {
    global $n;if(!$ok) throw new LogicException($label);++$n;
}
$dir=dirname(__DIR__).'/system/core/diagnostics';
$index=cms_locale_index($dir.'/locales');
$source=['checked'=>9,'changed'=>['a.php'],'missing'=>['b.php'],'unexpected'=>[],'unreadable'=>[]];
$log=['fatal'=>3,'warning'=>4,'notice'=>2,'deprecated'=>1,'private'=>'PRIVATE_FIXTURE_SECRET'];
$factKeys=array_keys(cms_diag_admin_labels('en'));
$stateKeys=['ok','warning','error','unavailable'];
$aiKeys=['disabled','unchanged','not-authorized','failed','ok'];
foreach(CMS_LOCALE_IDS as $lang) {
    $rows=cms_locale_rows($dir.'/locales',$lang);
    foreach($index['ids'] as $key=>$id) if($id>0)
        dl_check(trim($rows[$id-1]??'')!==''&&cms_mt('diagnostics',$key,'',$lang)===$rows[$id-1],'literal diagnostic slot '.$lang.'/'.$key);
    $labels=cms_diag_admin_labels($lang);$states=cms_diag_admin_states($lang);$ai=cms_diag_admin_ai_labels($lang);
    dl_check(array_keys($labels)===$factKeys&&array_keys($states)===$stateKeys&&array_keys($ai)===$aiKeys,'stable diagnostic identifiers '.$lang);
    foreach([$labels,$states,$ai] as $set) foreach($set as $key=>$value)
        dl_check($value!==''&&$value!==$key,'localized diagnostic label '.$lang.'/'.$key);
    $text=cms_diag_admin_value_text('source_integrity',$source,$lang);
    dl_check(str_contains($text,'9')&&str_contains($text,'1')&&!str_contains($text,'a.php')&&!str_contains($text,'%d'),'count-only source display '.$lang);
    $text=cms_diag_admin_value_text('php_error_sample',$log,$lang);
    dl_check(str_contains($text,cms_mt('diagnostics','log_fatal','',$lang))&&!str_contains($text,'PRIVATE_FIXTURE_SECRET'),'localized log counters '.$lang);
    dl_check(cms_diag_admin_value_text('db_private_mode',true,$lang)===cms_t('yes',$lang),'localized Boolean '.$lang);
    $audit=['suite'=>1,'checked'=>8,'current'=>4,'missing'=>1,'stale'=>1,'mismatch'=>1,'fallback'=>1,'more'=>true,'next_after'=>'PRIVATE_CURSOR'];
    $text=cms_diag_admin_value_text('db_title_index',$audit,$lang);
    dl_check($text===sprintf(cms_mt('diagnostics','db_title_index_counts','',$lang),8,4,1,1,1,1)&&
        !str_contains($text,'PRIVATE_CURSOR'),'localized bounded index counters '.$lang);
    $text=cms_diag_admin_value_text('media_audit',['files'=>4,'bytes'=>100,'referenced'=>3,'candidates'=>1,'duplicates'=>1,'missing'=>0,'errors'=>0,'raw'=>'PRIVATE_PATH'],$lang);
    dl_check($text===sprintf(cms_mt('diagnostics','media_audit_counts','',$lang),4,100,3,1,1,0,0)&&!str_contains($text,'PRIVATE_PATH'),'localized aggregate media audit '.$lang);
    foreach(cms_diag_smoke_keys() as $key) dl_check(cms_diag_smoke_label($key,$lang)!==$key,'localized probe label '.$lang.'/'.$key);
    $_GET=['lang'=>$lang];
    dl_check(cms_diag_admin_url(['p'=>2])==='/vid/core.php?view=diagnostics&p=2&lang='.$lang,'private UI locale retained '.$lang);
}
$admin=file_get_contents($dir.'/admin.php');
dl_check(preg_match('/[\x{0400}-\x{04ff}]/u',$admin)===0,'no untranslated Cyrillic prose in monitor controller');
echo 'DIAGNOSTICS_LOCALIZATION=PASS languages='.count(CMS_LOCALE_IDS).' checks='.$n.PHP_EOL;
