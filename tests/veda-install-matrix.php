<?php
// SPDX-License-Identifier: MIT
// Real clean composition tests; the launcher creates a separate installation
// tree for each locale. No renderer/provider admission or production data.
if(PHP_SAPI!=='cli'||$argc!==2)exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/install-site.php';
require DR.'/system/core/db-update.php';
require_once DR.'/system/core/db-snapshot.php';
require_once DR.'/system/core/api.php';
function matrix_check(bool $ok,string $label): void {
    if(!$ok)throw new LogicException($label);
}
function matrix_state(PDO $db): array {
    $raw=$db->query("SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn();
    return json_decode($raw,true,32,JSON_THROW_ON_ERROR);
}
function matrix_active(PDO $db,array $wanted): void {
    $state=matrix_state($db);$enabled=array_keys(array_filter($state));
    sort($enabled,SORT_STRING);sort($wanted,SORT_STRING);
    matrix_check($enabled===$wanted,'Exact requested optional modules');
    foreach($wanted as $id)
        matrix_check(cms_module_installed($db,$id)!==null&&cms_module_schema_status($id,$db)['status']==='ready',
            'Current module schema: '.$id);
}
$optional=['astro-calculations','astro-calendar','astro-horary','astro-interpretation','astro-jyotish','astro-natal','astro-prashna','veda'];
$allBlocks=['geometry','position','astrology','astronomy'];
$origin='https://veda-install.example.test';
if($argv[1]==='components'){
    // The observer now includes astrology layers. Missing Astrology must
    // be rejected at composition, not silently enabled or bypassed.
    try {
        sps_install_choice(['mode'=>'manual','blocks'=>['geometry','position','astronomy'],'modules'=>['veda']]);
        throw new LogicException('Veda accepted without its required Astrology block');
    } catch(DomainException $e) {
        matrix_check(str_contains($e->getMessage(),'astrology'),'Missing required Astrology diagnosed');
    }
    $cases=[
        ['neutral',[],[]],
        ['astrology-library',['geometry','position','astrology'],[]],
        ['calculations',$allBlocks,['astro-calculations']],
        ['calendar',['geometry','position'],['astro-calendar']],
        ['interpretation',[],['astro-interpretation']],
        ['observer',$allBlocks,['veda']],
        ['prashna-independent',$allBlocks,['astro-prashna']],
        ['jyotish-independent',$allBlocks,['astro-jyotish']],
        ['natal-independent',$allBlocks,['astro-natal']],
        ['horary-independent',$allBlocks,['astro-horary']],
        ['calendar-interpretation',['geometry','position'],['astro-calendar','astro-interpretation']],
        ['observer-calculations',$allBlocks,['veda','astro-calculations']],
        ['all-optional',$allBlocks,$optional],
    ];
    foreach($cases as [$name,$blocks,$modules]){
        $plan=sps_install_choice(['mode'=>'manual','blocks'=>$blocks,'modules'=>$modules]);
        $db=cms_db_connect(':memory:');
        cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
        cms_transaction($db,static fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
        matrix_active($db,$modules);
        $ready=in_array('astrology',$blocks,true);
        matrix_check((cms_core_service_block_state('astrology',$db)==='ready')===$ready,'Independent Astrology readiness: '.$name);
        if($ready) {
            matrix_check(count(cms_core_api_call('block.astrology.divisions',[],CmsCoreApiContext::session($db),1)['divisions'])===16,'Shared Astrology usable without an application module');
        } else {
            try {cms_core_api_call('block.astrology.divisions',[],CmsCoreApiContext::session($db),1);throw new LogicException('Disabled Astrology operation accepted');}
            catch(DomainException $e) {}
        }
        matrix_check(cms_core_site_block_selection($db)===$blocks,'Exact selected blocks: '.$name);
        foreach($optional as $id){
            $want=in_array($id,$modules,true);
            matrix_check(cms_module_runtime_enabled($id,Module::registry(),matrix_state($db),$db)===$want,
                'Independent runtime state: '.$id);
            matrix_check((cms_module_installed($db,$id)!==null)===$want,'No unrelated module schema: '.$id);
        }
        cms_core_verify_schema($db,CMS_DB_SCHEMA);
        matrix_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'Foreign keys: '.$name);
        $update=cms_db_update_plan($db);
        matrix_check($update['core_blocks']['site_selected']===$blocks&&!$update['changed'],'No spurious update: '.$name);
        echo 'VEDA_COMPONENT_SCENARIO=PASS '.$name.PHP_EOL;
        $db=null;
    }
    exit;
}
$lang=$argv[1];
if(!in_array($lang,[...CMS_LOCALE_IDS,'sa'],true))exit(2);
if(cms_db_exists()||!cms_sqlite_supported(cms_sqlite_version()))
    throw new RuntimeException('Clean target runtime required');
$setup=cms_theme_setup('veda');
$plan=sps_install_choice(['mode'=>'theme','theme'=>'veda']);
$model=sps_install_profile_model(cms_site_builder_model(null,$origin),$lang,true,$setup);
$sections=['sections'=>$model['rows'],'sections_complete'=>'1','site_language'=>$lang];
sps_install_site(DR,'Veda fixture','owner@example.test',$origin,'fixture-'.bin2hex(random_bytes(12)),
    $sections,['mode'=>'theme','theme'=>'veda']);
$db=cms_db();$GLOBALS['Config']=(object)cms_site_config($db);
$public=cms_public_feature_policy($db)['permissions'];sort($public,SORT_STRING);
matrix_check($public===['module.astro-horary.chart','module.astro-jyotish.chart','module.astro-natal.chart','module.astro-prashna.chart','module.veda.calculate_astrology','module.veda.calculate_sky','module.veda.view_3d'],
    'Only observation and horary chart features are granted to guests at installation');
matrix_check(cms_site_config($db)['template']==='veda','Theme selected');
matrix_check(cms_language_settings()['default']===$lang,'Selected installation language');
matrix_check(cms_core_site_block_selection($db)===$allBlocks,'All selected technical libraries');
matrix_active($db,$plan['selection']['activate']);
matrix_check((int)$db->query('SELECT count(*) FROM core_accounts')->fetchColumn()===1,'Only fixture owner');
matrix_check((int)$db->query('SELECT count(*) FROM core_content_entries')->fetchColumn()===0,'No seeded content');
matrix_check((int)$db->query('SELECT count(*) FROM mod_astro_calculations__charts')->fetchColumn()===0,'No seeded charts');
matrix_check((int)$db->query('SELECT count(*) FROM mod_text_library__works')->fetchColumn()===0,'No seeded library');
$pages=[];
foreach($setup['module_pages'] as $entry){
    $row=cms_query($db,'SELECT p.uid,p.slug,b.config_json FROM core_pages p JOIN core_page_blocks b ON b.page_uid=p.uid WHERE p.slug=? AND b.module_id=?',
        [$entry['slug'],$entry['module']])->fetch();
    matrix_check($row!==false,'Real configured output: '.$entry['slug']);
    $pages[$entry['slug']]=$row;
    foreach(array_keys($entry['titles']) as $other)if($other!==$lang){
        $tr=cms_translation_record_read($db,'page',$row['uid'],$other);
        matrix_check($tr!==null&&$tr['title']===$entry['titles'][$other],'Localized output: '.$entry['slug'].'/'.$other);
    }
}
$config=json_decode($pages['astrology']['config_json'],true,32,JSON_THROW_ON_ERROR);
matrix_check($config['candidate_mode']==='off','No implicit calculation grant');
// All optional thematic modules can be disabled independently; no schema deletion,
// placement rewrite or state change in the other modules is allowed.
$before=matrix_state($db);
$placements=$db->query('SELECT * FROM core_page_blocks ORDER BY id')->fetchAll();
foreach($optional as $id){
    Module::setEnabled($id,false,true);
    $expected=$before;$expected[$id]=false;
    matrix_check(matrix_state($db)===$expected&&!Module::enabled($id),'Independent disable: '.$id);
    matrix_check(cms_module_installed($db,$id)!==null,'Disabled schema retained: '.$id);
    matrix_check($db->query('SELECT * FROM core_page_blocks ORDER BY id')->fetchAll()===$placements,'Placements retained');
    Module::setEnabled($id,true,false);
    matrix_check(matrix_state($db)===$before&&Module::enabled($id),'Independent reenable: '.$id);
}
cms_db_integrity($db,true);
$update=cms_db_update_plan($db);
matrix_check(!$update['changed']&&$update['core_blocks']['site_selected']===$allBlocks,'Update plan preserves composition');
// The standard snapshot writer sanitizes session/projection data. Inspect
// the independent copy, never restore it over the live fixture.
$file=sps_private_area('core-backups').'/veda-matrix.sqlite3';
$receipt=cms_db_snapshot_file($db,$file);
matrix_check(hash_file('sha256',$file)===$receipt['sha256'],'Verified backup digest');
$copy=cms_db_connect($file,true);
matrix_active($copy,$plan['selection']['activate']);
matrix_check(cms_core_site_block_selection($copy)===$allBlocks,'Backup selection');
matrix_check($copy->query('SELECT * FROM core_page_blocks ORDER BY id')->fetchAll()===$placements,'Backup placements');
cms_core_verify_schema($copy,CMS_DB_SCHEMA);
cms_db_integrity($copy,true);
$copy=null;
echo 'VEDA_CLEAN_INSTALL_AND_SNAPSHOT=PASS locale='.$lang.PHP_EOL;
