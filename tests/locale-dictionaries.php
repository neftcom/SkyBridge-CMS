<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/system/core/locale.php';
require_once DR.'/system/core/runtime-utilities.php';
require_once DR.'/error.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(RuntimeException|InvalidArgumentException|JsonException $e){ck(true,'invalid catalog rejected');return;}throw new LogicException('Invalid catalog accepted.');}
require_once __DIR__.'/locale-module-contract.php';
ck(cms_ui_languages()['sa']==='संस्कृतम्'&&CMS_AI_LANGUAGES['sa']==='Sanskrit','Sanskrit in the installed interface selector and AI language names');
foreach(['astro-horary','astro-natal','astro-calendar','astro-calculations','astro-interpretation','astro-prashna','astro-jyotish','veda','text-library'] as $module)
    ck(cms_test_locale_module_contract($module,'sa'),'complete Sanskrit module and shared strings '.$module);
ck(cms_content_language_code('sa-Latn')==='sa-latn','keep the script independently of the selected UI language');
$core=cms_core_dictionary();
foreach($core as $key=>$row) foreach(CMS_LOCALE_IDS as $lang) {
    $id=cms_locale_slot(CMS_LOCALE_DIR,$key);
    $code=sprintf('j%04d',$id);
    if ($row[$lang]==='') {ck(cms_t($key,$lang)===$key&&cms_t($code,$lang)===$code,'reserved slot '.$key.'/'.$lang);continue;}
    ck(cms_t($key,$lang)===$row[$lang]&&cms_t($code,$lang)===$row[$lang],'core '.$key.'/'.$lang);
}
$packages=array_merge(glob(DR.'/modules/*/locales'),glob(DR.'/system/core/*/locales'));
foreach($packages as $path) {
    $id=basename(dirname($path));$local=cms_module_dictionary($id);
    ck(isset($local['title'],$local['description']),'module metadata '.$id);
    foreach($local as $key=>$row) foreach(CMS_LOCALE_IDS as $lang) {
        $slot=cms_locale_slot($path,$key);$code=sprintf($slot<0?'j%04d':'m%04d',abs($slot));
        if ($row[$lang]==='') {ck(cms_mt($id,$key,'',$lang)===$key&&cms_mt($id,$code,'',$lang)===$code,'reserved module slot '.$id.'/'.$key.'/'.$lang);continue;}
        ck(cms_mt($id,$key,'',$lang)===$row[$lang]&&cms_mt($id,$code,'',$lang)===$row[$lang],'module '.$id.'/'.$key.'/'.$lang);
    }
    foreach(CMS_LOCALE_IDS as $lang) ck(cms_mt($id,'save','',$lang)===cms_t('save',$lang),'inherited shared key');
}
ck(cms_mt('contact-inbox','technical.cfg','','de')===cms_t('delivery','de'),'explicit cross-key alias');
ck(cms_mt('uninstalled-module','title','Manifest name','de')==='Manifest name','external manifest metadata fallback');
ck(cms_mt('uninstalled-module','missing_locale_key','fallback','de')==='fallback','unknown key fallback');
ck(cms_module_dictionary('../core')===[]&&cms_module_dictionary('x/y')===[],'unsafe module IDs ignored');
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
    ob_start();require DR.'/templates/base-minimal/components/photo-dialog.php';$html=ob_get_clean();
    foreach(['photo','photo_device','photo_library','photo_processing','photo_mode','photo_original','photo_crop','photo_fit','photo_stretch','photo_width','photo_height','photo_format','photo_quality','photo_horizontal','photo_vertical','photo_preview','photo_apply','editor_cancel'] as $key)
        ck(str_contains($html,cms_h(cms_t($key,$lang))),'photo '.$key.'/'.$lang);
    ck(str_contains($html,'data-mode')&&str_contains($html,'data-apply disabled'),'existing JS contract');
    // Real common panel markup in every supported locale, including escaping
    // and stable toggle identities; no technical sky-track label exposed.
    $view=['x'=>'0','y'=>'0','width'=>'100','height'=>'100','visible_layers'=>['sky-grid','sky-track-0'],'selected'=>null,'selection_scene_sha256'=>null];
    $visualizerModel=['view'=>$view,'default_view'=>$view,'width'=>100,'height'=>100,'scene_sha256'=>str_repeat('a',64),
        'title'=>'Preview','svg'=>'<svg></svg>','objects'=>[],'layers'=>[
            ['id'=>'sky-grid','visible'=>true],['id'=>'terrain-horizon','visible'=>false],['id'=>'sky-legend','visible'=>true],
            ['id'=>'axes','visible'=>true],['id'=>'categories','visible'=>true],
            ['id'=>'sky-track-0','visible'=>true,'label'=>cms_t('visualizer_sky_sun',$lang)],
            ['id'=>'series-0','visible'=>false,'label'=>'<script> & preview']]];
    ob_start();require DR.'/templates/admin/components/visualizer-panel.php';$html=ob_get_clean();
    foreach(['visualizer_layer_sky_grid','visualizer_layer_terrain_horizon','visualizer_layer_sky_legend',
        'visualizer_layer_chart_axes','visualizer_layer_categories','visualizer_sky_sun'] as $key)
        ck(str_contains($html,'<span>'.cms_h(cms_t($key,$lang)).'</span>'),'layer label '.$key.'/'.$lang);
    ck(str_contains($html,'data-visualizer-layer-menu>')&&str_contains($html,'data-visualizer-layer="sky-track-0" checked'),
        'collapsed menu and stable IDs '.$lang);
    ck(str_contains($html,'&lt;script&gt; &amp; preview')&&!str_contains($html,'<script> & preview')&&
        !str_contains($html,'<span>sky-track-0</span>'),'escaped labels '.$lang);
    ck(human_time(3600,$lang)==='1 '.cms_t('duration_hour_0',$lang),'localized duration');
    ck(Rdate('F Y',strtotime('2026-01-01 UTC'),$lang)===cms_t('month_1',$lang).' 2026','localized month');
}
ck(human_time(0)==='0 секунд'&&human_time(3600)==='1 час'&&human_time(7200)==='2 часа','existing Russian duration preserved');
ck(human_time(7200,'en')==='2 hours'&&human_time(0,'fr')==='0 seconde','plural policy');
echo "PASS: $n dictionary, inheritance, negative and actual template localization checks.\n";
