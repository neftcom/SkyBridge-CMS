<?php
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/install-site.php';
$source=dirname(__DIR__);
function veda_check($ok,$label): void {if(!$ok) throw new LogicException($label);}
function setup_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}throw new LogicException('Expected setup rejection.');}
$origin='https://veda.example.test';
$config=cms_theme_setup('veda');$base=cms_theme_setup('base-minimal');
veda_check(isset($config['home']['sa'])&&isset($base['home']['sa']),'Sanskrit starter home in both themes');
foreach($config['module_pages'] as $page) {
    veda_check(isset($page['titles']['sa'],$page['localized_config']['sa']),'Sanskrit starter titles and placement fields');
}

veda_check(!is_file($source.'/system/core/veda-setup.json')&&!is_file($source.'/install/demo/site.json')&&!is_file($source.'/system/core/composition-profiles.json'),'One source per template');
veda_check(array_keys(cms_theme_setup_catalogue())===['base-minimal','veda'],'Both recipes registered');
veda_check(array_keys(sps_site_template_catalog())===['base-minimal','veda']&&!sps_site_template_discovery()['errors'],'Theme catalogue');
foreach(sps_site_template_catalog() as $id=>$theme)
    veda_check(cms_package_version($theme['version']),'Independent theme package version: '.$id);
veda_check(sps_site_template_current('veda')==='veda'&&sps_site_template_current('base-minimal')==='base-minimal','Only the selected theme is current');
veda_check(sps_site_template_root('unknown')===realpath($source.'/templates/base-minimal'),'Safe visual fallback');
$plan=sps_install_choice(['mode'=>'theme','theme'=>'veda']);
veda_check($plan['theme']==='veda'&&$plan['selection']['blocks']===['geometry','position','astrology','astronomy']&&in_array('text-library',$plan['selection']['activate'],true),'Thematic composition');
foreach(['astro-calculations','astro-calendar','astro-horary','astro-interpretation','astro-jyotish','astro-natal','astro-prashna','veda'] as $candidate)
    veda_check(in_array($candidate,$plan['selection']['modules'],true)&&in_array($candidate,$plan['selection']['activate'],true),'Thematic module available; calculation grant remains separate');
$manual=sps_install_choice(['mode'=>'manual']);
veda_check($manual['database_engine']==='sqlite'&&sps_install_choice(['mode'=>'manual','database_engine'=>'sqlite'])['database_engine']==='sqlite','Explicit database installation contract');
setup_reject(fn()=>sps_install_choice(['mode'=>'manual','database_engine'=>'postgresql']));
setup_reject(fn()=>sps_install_choice(['mode'=>'theme','theme'=>'veda','database_engine'=>'postgresql']));
veda_check($manual['theme']==='base-minimal'&&$manual['selection']===['blocks'=>[],'modules'=>[],'activate'=>[]],'Manual setup has no implicit optional activation');
$chosen=sps_install_choice(['mode'=>'manual','blocks'=>['geometry','position','astronomy','astrology'],'modules'=>['astro-calculations']]);
veda_check($chosen['selection']['activate']===['astro-calculations'],'Manual selected component');
setup_reject(fn()=>sps_install_choice(['mode'=>'manual','modules'=>['astro-calculations']]));
setup_reject(fn()=>sps_install_choice(['mode'=>'manual','blocks'=>['geometry','position','astronomy'],'modules'=>['astro-calculations']]));
setup_reject(fn()=>sps_install_choice(['mode'=>'manual','blocks'=>['geometry'],'modules'=>['astro-calculations']]));
setup_reject(fn()=>sps_install_choice(['mode'=>'manual','blocks'=>['geometry','geometry']]));
setup_reject(fn()=>sps_install_choice(['mode'=>'theme','theme'=>'../veda']));
setup_reject(fn()=>sps_install_choice(['mode'=>'manual','modules'=>['file_manager']]));
$withPage=sps_install_choice(['mode'=>'manual','modules'=>['text-library'],'module_pages'=>[
    ['module'=>'text-library','slug'=>'books','title'=>'Books','config'=>['size'=>30,'collection'=>'']]]]);
$pages=sps_install_module_plan($origin,'en',$withPage['setup'],$withPage['selection']);
veda_check(count($pages)===1&&$pages[0]['slug']==='books'&&$pages[0]['config']['size']===30,'Manual output parameters');
setup_reject(fn()=>sps_install_choice(['mode'=>'manual','module_pages'=>[['module'=>'text-library','slug'=>'books','title'=>'Books','config'=>[]]]]));
$builder=cms_site_builder_model(null,$origin);
foreach(['ru','en','de','fr','it','be','sa'] as $locale) {
    $library=sps_install_module_plan($origin,$locale,$config,$plan['selection']);
    veda_check(array_column($library,'slug')===['library','astrology','horary','natal','prashna','jyotish']&&$library[0]['module']==='text-library'&&$library[0]['slug']==='library','Library configured');
    veda_check(str_contains($library[0]['config']['collection_labels'],'vedas|'),'Localized collections');
    veda_check($library[1]['module']==='astro-calculations'&&$library[1]['slug']==='astrology'&&
        $library[1]['config']['candidate_mode']==='off'&&$library[1]['title']===$config['module_pages'][1]['titles'][$locale],
        'Native personal chart page, no public candidate grant');
    $full=sps_install_profile_model($builder,$locale,true,$config);
    $quick=sps_install_profile_plan($builder,['profiles_complete'=>'1','profiles'=>array_keys($config['profiles'])],$locale,$config);
    foreach($config['profiles'] as $id=>$p) {
        $key='new-'.$id;$row=$full['rows'][$key];
        veda_check($row===$quick['sections'][$key]&&$row['address']===$p['address']&&$row['title']===$p['titles'][$locale]&&$row['active']===1,'Localized section');
    }
    $empty=sps_install_profile_model($builder,$locale,true,$base);
    veda_check(!array_filter($empty['rows'],static fn($r)=>$r['active']),'Manual sections initially off');
}
$root=sps_site_template_root('veda');$neutral=sps_site_template_root('base-minimal');
veda_check(isset(cms_theme_manifest($root)['files']['admin/dashboard-links.php'])&&
    cms_theme_file($root,'admin/dashboard-links.php')!==null,'Theme owns optional owner dashboard link');
veda_check(!isset(cms_theme_manifest($neutral)['files']['admin/dashboard-links.php'])&&
    cms_theme_file($neutral,'admin/dashboard-links.php')===null,'Neutral theme does not carry thematic link');
veda_check(!str_contains(file_get_contents($source.'/templates/admin/dashboard.php'),'veda-astro')&&
    !str_contains(file_get_contents($source.'/vid/index.php'),'astro-calendar'),'Common dashboard and controller contain no thematic route');
foreach($config['core_blocks'] as $id=>$pin) veda_check($pin['version']===cms_core_service_blocks()[$id]['version'],'Current thematic version pin');
foreach($config['modules'] as $id=>$pin) veda_check(version_compare(cms_module_package($id)['version'],$pin['min_version'],'>='),'Compatible module pin: '.$id);
foreach([...CMS_LOCALE_IDS,'sa'] as $lang) {
    veda_check(cms_theme_editor_label('site/astro-workflows.php','veda_workflows_file','veda',$lang)===cms_tt('veda','veda_workflows_file',$lang),'Theme editor uses selected theme locale');
    veda_check(cms_theme_editor_label('admin/dashboard-links.php','veda_calendar_workflow','veda',$lang)===cms_tt('veda','veda_calendar_workflow',$lang),'Localized Veda dashboard file label');
    veda_check(cms_theme_editor_label('site/workspaces.php','veda_workspace_title','veda',$lang)===cms_tt('veda','veda_workspace_title',$lang),'Localized workspace file label');
}
// The shared spatial-result template serves both site and administration.
// Exercise actual locale resolution and both distance reference frames.
if(!defined('DR'))define('DR',$source);
$renderSamples=static function(string $mode,string $lang,bool $native=false)use($source): string {
    $_GET['lang']=$lang;
    $h='cms_h';$t=static fn(string $key):string=>cms_h(cms_mt('veda',$key));
    $result=['rendererUnavailable'=>false,'model'=>['observation'=>['mode'=>$mode],
        'samples'=>[['body'=>'sun','altitude_degrees'=>'-57.096','azimuth_degrees'=>'8.187','distance_km'=>'147349962'],
            ['body'=>'moon','altitude_degrees'=>'-62.118','azimuth_degrees'=>'349.905','distance_km'=>'411365']]]];
    if($native){$result['model']['observation']['terrain_surface']=['faces'=>1];$result['model']['native_terrain_metrics']=['format'=>1];$result['model']['native_terrain_solar']=['format'=>1];$result['model']['terrain_detail']=['format'=>1];$result['model']['terrain_evidence']=['format'=>1];
        $visualizerSectionMarkup='<p>Section fixture</p>';$visualizerSectionBearing=90;$visualizerSectionDigest=str_repeat('a',64);
        $result['model']['section_solar_timeline']=['format'=>1];}
    ob_start();require $source.'/templates/admin/modules/veda/spatial-result.php';return ob_get_clean();
};
$previousGet=$_GET;
foreach([...CMS_LOCALE_IDS,'sa'] as $lang)foreach(['topocentric-geometric'=>'sample_distance_topocentric_km','geocentric'=>'sample_distance_geocentric_km'] as $mode=>$key) {
    $html=$renderSamples($mode,$lang);
    veda_check(preg_match('~<div data-result-panel="samples"[^>]*>.*?<thead>(.*?)</thead>~s',$html,$match)===1,'Sample table exists');
    preg_match_all('~<th scope="col">(.*?)</th>~s',$match[1],$head);
    $headers=array_map(static fn(string $s):string=>html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8'),$head[1]);
    veda_check($headers===[cms_mt('veda','body','',$lang),cms_t('visualizer_sky_altitude',$lang),
        cms_mt('veda','sample_azimuth','',$lang),cms_mt('veda',$key,'',$lang)],'Correct sample headings: '.$lang.' '.$mode);
    veda_check($headers[2]!==cms_t('visualizer_azimuth',$lang)&&$headers[3]!==cms_t('visualizer_terrain_distance',$lang),'No camera or terrain headings');
    veda_check(preg_match('~<template data-visualizer-model>(.*?)</template>~s',$html,$match)===1,'Sample model exists');
    $model=json_decode(html_entity_decode($match[1],ENT_QUOTES|ENT_HTML5,'UTF-8'),true,32,JSON_THROW_ON_ERROR);
    veda_check(array_column($model['samples'],'distance_km')===['147349962','411365'],'Unchanged distance in kilometres');
    foreach(['sphere','horizontal','meridian','vertical','custom'] as $view)veda_check(str_contains($html,'data-view-tab="'.$view.'"'),'Analytical view without DEM: '.$view);
    veda_check(str_contains($html,'data-display-menu')&&!str_contains($html,'data-map-menu')&&str_contains($html,'data-earth-zoom')&&
        str_contains($html,'data-earth-view="overview"')&&str_contains($html,'data-earth-view="local"')&&!str_contains($html,'data-camera-reset="cesium"')&&str_contains($html,'data-earth-globe')&&
        str_contains($html,'data-sky-grid')&&str_contains($html,'data-initial-view="unified"')&&
        !str_contains($html,'data-spatial-panel-toggle')&&!str_contains($html,'data-renderer="three"')&&
        !str_contains($html,'data-spatial-view='),'One native scene, independent layer menus');
    veda_check(!str_contains($html,'data-result-panel="native-metrics"'),'No native metrics for reference sky');
    veda_check(!str_contains($html,'data-native-gradient-map'),'No gradient diagram for reference sky');
    veda_check(!str_contains($html,'data-terrain-detail-refine'),'No native navigator for reference sky');
    if($mode==='topocentric-geometric'){
        $ground=$renderSamples($mode,$lang,true);
        veda_check(str_contains($ground,'data-result-panel="native-metrics"')&&str_contains($ground,'data-native-metrics-rows')&&
            str_contains($ground,cms_h(cms_mt('veda','native_metrics','',$lang))),'Native result tab with localized heading');
        veda_check(str_contains($ground,'data-native-gradient-map')&&str_contains($ground,'data-gradient-chooser')&&
            str_contains($ground,cms_h(cms_mt('veda','gradient_map_title','',$lang))),'Native gradient diagram with localized heading');
        veda_check(str_contains($ground,'data-native-solar-map')&&str_contains($ground,'data-result-panel="solar-cells"')&&
            str_contains($ground,cms_h(cms_mt('veda','solar_analysis','',$lang))),'Native solar map and table localized');
        veda_check(str_contains($ground,'data-native-solar-surface-status')&&str_contains($ground,'data-solar-surface')&&
            str_contains($ground,cms_h(cms_mt('veda','solar_surface_layer','',$lang))),'Native solar surface control localized');
        veda_check(str_contains($ground,'data-section-shadow-toggle')&&str_contains($ground,'data-section-shadow-results')&&
            str_contains($ground,cms_h(cms_mt('veda','section_solar_dynamic','',$lang))),'Section solar timeline localized');
        veda_check(str_contains($ground,'data-terrain-detail-refine')&&str_contains($ground,'data-terrain-map-density-choice')&&
            str_contains($ground,cms_h(cms_mt('veda','terrain_detail_refine','',$lang))),'Shared detail navigator localized');
        veda_check(str_contains($ground,'data-terrain-evidence')&&str_contains($ground,'data-evidence-submit')&&
            str_contains($ground,cms_h(cms_mt('veda','terrain_evidence_help','',$lang))),'Explicit evidence selector localized');
    }
}
$_GET=$previousGet;
echo "VEDA_SAMPLE_UNITS=PASS locales=7 frames=2\n";
require_once $source.'/templates/veda/site/workspaces.php';
foreach(['visualizer','astronomy','astrology'] as $mode)veda_check(veda_workspace_mode($mode)==='astrology','Legacy observer alias: '.$mode);
veda_check(veda_workspace_mode('unknown')===null&&veda_workspace_mode([])===null,'Unknown workspace rejected');
echo "VEDA_SETUP_CONTRACT=PASS\n";
