<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/install-site.php';
require DR.'/system/core/db-update.php';
function common_install_check(bool $ok,string $label): void {
    if(!$ok) throw new LogicException($label);
}
$modules=['ai-chat','avatars','contact-inbox','feeds','max','news-digest','payments','site-diagnostics','sitemap','telegram','text-library'];
foreach([[], $modules] as $chosen) {
    $blocks=$chosen?['geometry','position','astronomy']:[];
    $plan=sps_install_choice(['mode'=>'manual','blocks'=>$blocks,'modules'=>$chosen]);
    $db=cms_db_connect(':memory:');
    cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
    cms_transaction($db,static fn(PDO $db)=>sps_install_components_inside($db,$plan,'https://setup.example.test'));
    $state=json_decode($db->query("SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn(),true,32,JSON_THROW_ON_ERROR);
    $enabled=array_keys(array_filter($state));sort($enabled,SORT_STRING);
    common_install_check($enabled===$chosen,'Exactly chosen modules activated');
    common_install_check(cms_core_site_block_selection($db)===$blocks,'Exact selected blocks');
    foreach($modules as $id) {
        $ready=cms_module_schema_status($id,$db);
        if(in_array($id,$chosen,true)) common_install_check($ready['status']==='ready','Module schema not ready: '.$id);
        else common_install_check(empty($state[$id]),'Unexpected enabled module: '.$id);
    }
    if($chosen) foreach(['mod_payments__services','mod_payments__orders'] as $table)
        common_install_check((int)$db->query('SELECT count(*) FROM '.$table)->fetchColumn()===0,'Payment data must start empty');
    common_install_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'Invalid foreign key');
    cms_core_verify_schema($db,CMS_DB_SCHEMA);
    $update=cms_db_update_plan($db);
    common_install_check($update['core_blocks']['site_selected']===$blocks,'Update preserves site blocks');
    echo 'COMMON_MODULE_INSTALLATION=PASS modules='.count($chosen).PHP_EOL;
    $db=null;
}
