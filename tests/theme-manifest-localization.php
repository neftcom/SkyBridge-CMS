<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/install-site.php';
$n=0;
function manifest_check(bool $ok,string $label): void {global $n;if(!$ok) throw new LogicException($label);++$n;}
function manifest_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|DomainException $e){manifest_check(true,'reject');return;}throw new LogicException('Invalid manifest accepted.');}
$catalogue=cms_theme_setup_catalogue();
$packages=cms_module_installation_packages();
foreach($catalogue as $id=>$recipe) {
    manifest_check(cms_theme_setup_validate($recipe,$id)===$recipe,'canonical theme');
    $plan=cms_theme_setup_component_plan($recipe,$packages);
    foreach(CMS_LOCALE_IDS as $locale) {
        manifest_check(trim(cms_tt($id,'title',$locale))!==''&&trim(cms_tt($id,'description',$locale))!=='','theme metadata');
        $pages=sps_install_module_plan('https://setup.example.test',$locale,$recipe,$plan);
        manifest_check(count($pages)===count($recipe['module_pages']),'all localized pages');
        foreach($pages as $i=>$page) manifest_check($page['title']===$recipe['module_pages'][$i]['titles'][$locale],'exact page locale');
    }
}
$base=$catalogue['base-minimal'];
$bad=$base;unset($bad['home']['be']);manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$bad=$base;$bad['home']['xx']='Unexpected';manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$bad=$base;$bad['home']['de']=' ';manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$labels=array_fill_keys(CMS_LOCALE_IDS,'Section');
$profile=['address'=>'/knowledge','view'=>'cards','allow_create'=>0,'titles'=>$labels];
$bad=$base;$bad['profiles']=['news'=>$profile];unset($bad['profiles']['news']['titles']['fr']);manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$bad=$base;$bad['profiles']=['news'=>$profile,'blog'=>$profile];manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$bad=$base;$bad['profiles']=['news'=>array_replace($profile,['address'=>'https://another.example/knowledge'])];manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$bad=$base;$bad['profiles']=['news'=>array_replace($profile,['view'=>'not-a-view'])];manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$page=['module'=>'text-library','slug'=>'library','titles'=>$labels,'config'=>['size'=>20],
    'localized_config'=>array_fill_keys(CMS_LOCALE_IDS,['collection_labels'=>"books|Books\npoetry|Poetry"])];
$module=['setup_localized_fields'=>['collection_labels'=>'keyed_labels']];
cms_theme_setup_localized_config($page,$module);manifest_check(true,'stable keys');
$bad=$page;$bad['localized_config']['xx']=$bad['localized_config']['en'];manifest_reject(fn()=>cms_theme_setup_localized_config($bad,$module));
$bad=$page;unset($bad['localized_config']['be']);manifest_reject(fn()=>cms_theme_setup_localized_config($bad,$module));
foreach(array_diff(array_keys(cms_locale_names()),CMS_LOCALE_IDS) as $locale) {
    $extra=$page;$extra['localized_config'][$locale]=$extra['localized_config']['en'];
    manifest_reject(fn()=>cms_theme_setup_localized_config($extra,$module));
    $extra['titles'][$locale]=$extra['titles']['en'];
    cms_theme_setup_localized_config($extra,$module);manifest_check(true,'installed extra locale');
}
$bad=$page;$bad['localized_config']['be']['collection_labels']="books|Кнігі\npoetry|Паэзія";
cms_theme_setup_localized_config($bad,$module);manifest_check(true,'translated labels preserve keys');
foreach(['books|Books','other|Books',"poetry|Poetry\nbooks|Books","books|Books\nbooks|Duplicate","books|"] as $value) {
    $bad=$page;$bad['localized_config']['be']['collection_labels']=$value;manifest_reject(fn()=>cms_theme_setup_localized_config($bad,$module));
}
$bad=$page;$bad['localized_config']['be']['size']='30';manifest_reject(fn()=>cms_theme_setup_localized_config($bad,$module));
$bad=$page;foreach($bad['localized_config'] as &$config) $config=['unknown'=>'Label'];unset($config);manifest_reject(fn()=>cms_theme_setup_localized_config($bad,$module));
$bad=$page;unset($bad['localized_config']['be']['collection_labels']);manifest_reject(fn()=>cms_theme_setup_localized_config($bad,$module));
$manual=$page;$manual['titles']=['en'=>$page['titles']['en']];$manual['localized_config']=['en'=>$page['localized_config']['en']];
cms_theme_setup_localized_config($manual,$module);manifest_check(true,'manual placement with matching locale');
$recipe=$base;$recipe['modules']['text-library']=['api'=>1,'min_version'=>'0.1.0','activate'=>true];$recipe['module_pages']=[$page];
$bad=$recipe;unset($bad['module_pages'][0]['localized_config']['be']);manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$bad=$recipe;unset($bad['module_pages'][0]['titles']['fr']);manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$bad=$recipe;$bad['profiles']=['news'=>array_replace($profile,['address'=>'/library'])];manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
$bad=$recipe;$bad['modules']['text-library']['activate']=false;manifest_reject(fn()=>cms_theme_setup_validate($bad,'fixture'));
manifest_check(cms_keyed_labels(" books | Books\r\npoetry|Poetry\n")===['books'=>'Books','poetry'=>'Poetry'],'single canonical label parser');
$known=cms_core_service_blocks();
$deployed=cms_core_service_block_selection();$report=cms_core_service_block_inventory($packages,$deployed);
manifest_check(array_diff_key($known,$report['blocks'])===[],'complete inventory');
$none=cms_core_service_block_inventory($packages,[]);
foreach($none['blocks'] as $row) manifest_check($row['state']==='disabled'&&!$row['site_selected'],'disabled independent of installed bytes');
manifest_check((cms_core_service_block_inventory([],['unregistered-fixture'])['issues']['unregistered-fixture']??null)==='unknown','unknown selection diagnosis');
foreach(array_intersect(['geometry','position','astronomy','astrology'],array_keys($known)) as $id) foreach(CMS_LOCALE_IDS as $locale) {
    manifest_check(cms_core_service_block_label($id,$locale)!==$id,'localized block title');
    manifest_check(cms_core_service_block_label($id,$locale,true)!=='','localized block description');
}
echo "THEME_MANIFEST_LOCALIZATION=PASS checks=$n\n";
