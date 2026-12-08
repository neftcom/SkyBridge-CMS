<?php
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/install-site.php';
require DR.'/system/core/db-update.php';
function setup_apply_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
foreach([
    ['mode'=>'manual'],
    ['mode'=>'manual','blocks'=>['geometry'],'modules'=>['geometry-consumer-fixture']],
    ['mode'=>'theme','theme'=>'fixture-theme']
] as $choice) {
    $plan=sps_install_choice($choice);
    $db=cms_db_connect(':memory:');
    cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
    cms_transaction($db,static fn(PDO $db)=>sps_install_components_inside($db,$plan,'https://setup.example.test'));
    $selected=cms_core_site_block_selection($db);
    setup_apply_check($selected===$plan['selection']['blocks'],'Persisted site blocks');
    $raw=$db->query("SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn();
    $state=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    $enabled=array_keys(array_filter($state));$want=$plan['selection']['activate'];sort($enabled);sort($want);
    setup_apply_check($enabled===$want,'Exactly selected optional modules activated');
    foreach($want as $id) setup_apply_check(cms_module_installed($db,$id)!==null,'Schema prepared before placement');
    $p=cms_module_package('geometry-consumer-fixture');$registry=cms_module_raw_registry();
    setup_apply_check(cms_module_runtime_enabled('geometry-consumer-fixture',$registry,$state,$db)===in_array('geometry-consumer-fixture',$want,true),'Runtime respects site composition');
    $update=cms_db_update_plan($db);
    setup_apply_check($update['core_blocks']['site_selected']===$selected,'Update uses preserved site selection');
    setup_apply_check(cms_core_service_block_selection()===['geometry','position','astronomy','astrology'],'Deployment catalogue unchanged');
    $db=null;
}
echo "THEME_SETUP_COMPONENT_APPLY_FIXTURE=PASS\n";
