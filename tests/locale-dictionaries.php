<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/system/core/locale.php';
require_once DR.'/system/core/runtime-utilities.php';
require_once DR.'/error.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(RuntimeException|InvalidArgumentException|JsonException $e){ck(true,'invalid catalog rejected');return;}throw new LogicException('Invalid catalog accepted.');}
$core=cms_core_dictionary();
foreach($core as $key=>$row) foreach(CMS_LOCALE_IDS as $lang) ck(cms_t($key,$lang)===$row[$lang]&&$row[$lang]!=='','core '.$key.'/'.$lang);
$packages=array_merge(glob(DR.'/modules/*/locales.json'),glob(DR.'/system/core/*/locales.json'));
foreach($packages as $path) {
    $id=basename(dirname($path));$local=cms_module_dictionary($id);
    ck(isset($local['title'],$local['description']),'module metadata '.$id);
    foreach($local as $key=>$row) foreach(CMS_LOCALE_IDS as $lang) ck(cms_mt($id,$key,'',$lang)===$row[$lang],'module '.$id.'/'.$key.'/'.$lang);
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_mt($id,'save','',$lang)===cms_t('save',$lang),'inherited shared key');
}
ck(cms_mt('contact-inbox','technical.cfg','','de')===cms_t('delivery','de'),'explicit cross-key alias');
ck(cms_mt('uninstalled-module','title','Manifest name','de')==='Manifest name','external manifest metadata fallback');
ck(cms_mt('uninstalled-module','missing_locale_key','fallback','de')==='fallback','unknown key fallback');
ck(cms_module_dictionary('../core')===[]&&cms_module_dictionary('x/y')===[],'unsafe module IDs ignored');
$test=cms_dictionary_expand(['common'=>['Shared'],'alias'=>'common']);
ck($test['alias']===$test['common']&&count($test['alias'])===6,'invariant term and direct reference');
$local=cms_dictionary_expand(['new'=>'alias','other'=>['Other']],$test);
ck($local['new']===$test['common']&&$local['other']['be']==='Other','module resolves shared alias');
foreach([['bad'=>[]],['bad'=>['ru'=>'text']],['bad'=>['a','b']],['bad'=>[false]],['bad'=>['']],['../key'=>['text']],['bad'=>null],['bad'=>'missing'],['a'=>'b','b'=>'a'],['a'=>'b','b'=>'c','c'=>['text']]] as $bad) reject(fn()=>cms_dictionary_expand($bad));
reject(fn()=>cms_dictionary_expand(['local'=>['one'],'alias'=>'local'],$core));
$tmp=sys_get_temp_dir().'/cms-locale-'.bin2hex(random_bytes(8));mkdir($tmp,0700);
try {
    reject(fn()=>cms_dictionary_read($tmp.'/absent.json'));
    file_put_contents($tmp.'/bad.json','{"bad":');reject(fn()=>cms_dictionary_read($tmp.'/bad.json'));
    file_put_contents($tmp.'/bad.json','["text"]');reject(fn()=>cms_dictionary_read($tmp.'/bad.json'));
    file_put_contents($tmp.'/good.json','{"one":["text"]}');symlink($tmp.'/good.json',$tmp.'/link.json');reject(fn()=>cms_dictionary_read($tmp.'/link.json'));
    ck(cms_dictionary_read($tmp.'/good.json')===['one'=>['text']],'normal file read');
} finally {foreach(glob($tmp.'/*') as $path) unlink($path);rmdir($tmp);}
// Check actual templates, not only the data. Use the existing language policy;
// no site setup, write operation or SQL initialization is needed here.
$Config=(object)['adminEmail'=>'admin<test@example.org'];$User=(object)['causeBan'=>'<script>unsafe</script>','timeBan'=>time()+3600];
foreach(CMS_LOCALE_IDS as $lang) {
    $_GET=['lang'=>$lang];$_COOKIE=[];$_SERVER['REQUEST_METHOD']='GET';
    foreach(['ban'=>'ban_title','ipban'=>'ip_ban','template_not_found'=>'theme_missing','refer'=>'panel_open'] as $name=>$key) {
        ob_start();require DR.'/templates/'.$name.'.php';$html=ob_get_clean();
        ck(str_contains($html,'lang="'.$lang.'"')&&str_contains($html,cms_h(cms_t($key,$lang))),'localized template '.$name.'/'.$lang);
        ck(!str_contains($html,'<script>unsafe')&&!str_contains($html,'admin<test'),'escaping '.$name.'/'.$lang);
    }
    ob_start();require DR.'/templates/admin/components/photo-dialog.php';$html=ob_get_clean();
    foreach(['photo','photo_device','photo_library','photo_processing','photo_mode','photo_original','photo_crop','photo_fit','photo_stretch','photo_width','photo_height','photo_format','photo_quality','photo_horizontal','photo_vertical','photo_preview','photo_apply','editor_cancel'] as $key)
        ck(str_contains($html,cms_h(cms_t($key,$lang))),'photo '.$key.'/'.$lang);
    ck(str_contains($html,'data-mode')&&str_contains($html,'data-apply disabled'),'existing JS contract');
    ck(human_time(3600,$lang)==='1 '.cms_t('duration_hour_0',$lang),'localized duration');
    ck(Rdate('F Y',strtotime('2026-01-01 UTC'),$lang)===cms_t('month_1',$lang).' 2026','localized month');
}
ck(human_time(0)==='0 секунд'&&human_time(3600)==='1 час'&&human_time(7200)==='2 часа','existing Russian duration preserved');
ck(human_time(7200,'en')==='2 hours'&&human_time(0,'fr')==='0 seconde','plural policy');
echo "PASS: $n dictionary, inheritance, negative and actual template localization checks.\n";
