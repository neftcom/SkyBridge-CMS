<?php
// Isolated production DDL, real component settings providers, no live site.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/core/theme-reconfigure.php';
require_once DR.'/system/core/api.php';
require_once DR.'/system/core/composition-profiles.php';
$n=0;function ck($ok,string $label): void {global $n;if(!$ok)throw new LogicException($label);++$n;}
function denied(callable $fn,string $label): void {
    try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){ck(true,$label);return;}
    throw new LogicException('Expected refusal: '.$label);
}
$origin='https://setup.example.test';$blocks=['geometry','dep-left','dep-right','dep-top'];$mods=['news-digest'];
$make=static function(): PDO {$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));return $db;};
$db=$make();
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$choices=['mode'=>'manual','blocks'=>$blocks,'modules'=>$mods,'component_settings'=>[
    'core:language'=>['version'=>1,'values'=>['digest'=>'en']],
    'block:dep-left'=>['version'=>1,'values'=>['shift'=>5]],
    'module:news-digest'=>['version'=>1,'values'=>['sort_order'=>'oldest']]
]];
$plan=sps_install_choice($choices);
ck(count($plan['settings_plan'])===3&&!function_exists('sps_digest_header'),'Preflight does not execute module adapter');
foreach([
    ['core:language'=>['version'=>2,'values'=>['digest'=>'en']]],
    ['core:language'=>['version'=>1,'values'=>['password'=>'x']]],
    ['core:language'=>['version'=>1,'values'=>['digest'=>'not-supported']]],
    ['block:geometry'=>['version'=>1,'values'=>['shift'=>1]]],
    ['block:dep-left'=>['version'=>1,'values'=>['shift'=>'5']]],
    ['block:dep-left'=>['version'=>1,'values'=>['shift'=>181]]],
    ['block:dep-left'=>['version'=>1,'values'=>['invert'=>1]]],
    ['module:news-digest'=>['version'=>1,'values'=>['sort_order'=>'sql']]],
    ['module:news-digest'=>['version'=>1,'values'=>['sources'=>[]]]],
    ['module:avatars'=>['version'=>1,'values'=>['mode'=>'neutral']]],
    ['core:language'=>['version'=>1,'values'=>[]]]
] as $bad) denied(fn()=>sps_install_choice(array_replace($choices,['component_settings'=>$bad])),'Invalid recipe rejected');
denied(fn()=>sps_install_choice(['mode'=>'manual','component_settings'=>['module:news-digest'=>['version'=>1,'values'=>['sort_order'=>'oldest']]]]),'Unselected module');
$recipe=cms_theme_setup('fixture-theme');$packages=cms_module_installation_packages();
$bad=$recipe;$bad['modules']['news-digest']['activate']=false;
denied(fn()=>cms_theme_setup_component_plan($bad,$packages),'Inactive module settings denied');
$tx(static function(PDO $db): void {
    $old=cms_language_settings_snapshot($db);cms_language_save_inside($db,'de','ru',cms_language_revision($old));
});
$tx(fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
ck(cms_language_settings_snapshot($db)===['default'=>'de','digest'=>'en'],'Installation preserves chosen site language');
ck(sps_digest_header($db)['sort_order']==='oldest','Installation calls actual module writer');
ck(cms_component_block_values('dep-left',$db)===['invert'=>false,'shift'=>5],'Declared block defaults and patch');
$context=CmsCoreApiContext::session($db,$origin);
$run=static fn($id)=>cms_core_api_call('block.'.$id.'.run',['degrees'=>'-30'],$context,1);
ck($run('dep-left')['unsigned']==='335.0000000000','Installed setting used by actual block API');
$source='https://example.test/feed';
sps_digest_change(static function(array &$s)use($source):void {$s['sources']=[$source];$s['source_types']=[$source=>'json'];$s['topics']=['news'=>['name'=>'News','criteria'=>'Public reports']];},$db,[]);
$db->exec("INSERT INTO mod_news_digest__record_rows(space,record_key,item_id,position,fields_json)
 VALUES('module:news-digest','catalog.dat','".str_repeat('a',64)."',0,'{\"title\":\"Fixture report\"}')");
$queue=static fn()=> $db->query('SELECT * FROM mod_news_digest__record_rows ORDER BY position')->fetchAll();
$rows=$queue();$head=sps_digest_header($db);
$review=static fn()=> $tx(fn(PDO $db)=>cms_theme_reconfigure_review($db,'fixture-theme',$origin,'en'));
$apply=static fn($p,$ids)=>$tx(fn(PDO $db)=>cms_theme_reconfigure_inside($db,'fixture-theme',$origin,'en',$p['stamp'],$ids));
$p=$review();$settings=array_keys(array_filter($p['actions'],static fn($a)=>$a['kind']==='setting'));
ck(count($settings)===6&&$p['stamp']===$review()['stamp'],'Stable per-field plan');
ck($p['actions']['setting:block:dep-left:shift']['before']===5&&$p['actions']['setting:block:dep-left:shift']['value']===15,'Visible exact field delta');
$only=['setting:block:dep-left:shift','setting:module:news-digest:sort_order'];
$apply($p,$only);
ck(cms_component_block_values('dep-left',$db)===['invert'=>false,'shift'=>15],'Unselected setting preserved');
ck(cms_component_block_values('dep-right',$db)===['invert'=>false,'shift'=>0],'Unselected block unchanged');
ck($run('dep-left')['unsigned']==='345.0000000000','Runtime sees updated settings');
ck(sps_digest_header($db)['sort_order']==='newest'&&$queue()===$rows&&sps_digest_header($db)['sources']===$head['sources'],'Shared digest writer preserves queue and sources');
ck(cms_language_settings_snapshot($db)['digest']==='en','Unselected core setting unchanged');
denied(fn()=> $apply($p,['setting:core:language:digest']),'Stale plan rejected');
$p=$review();$rev=$p['actions']['setting:core:language:digest']['snapshot']['revision'];
$tx(static function(PDO $db):void {
    $old=cms_language_settings_snapshot($db);cms_language_save_inside($db,$old['default'],'it',cms_language_revision($old));
    $old=cms_language_settings_snapshot($db);cms_language_save_inside($db,$old['default'],'en',cms_language_revision($old));
});
ck($review()['actions']['setting:core:language:digest']['snapshot']['revision']>$rev,'Ordinary writer advances same revision');
denied(fn()=> $apply($p,['setting:core:language:digest']),'ABA setting edit invalidates review');
$p=$review();$rest=array_keys(array_filter($p['actions'],static fn($a)=>$a['kind']==='setting'));
try {
    $tx(static function(PDO $db)use($p,$rest,$origin):void {
        cms_theme_reconfigure_inside($db,'fixture-theme',$origin,'en',$p['stamp'],$rest);
        throw new RuntimeException('fixture rollback');
    });
    throw new LogicException('Expected rollback');
} catch(RuntimeException $ex) {ck($ex->getMessage()==='fixture rollback','Rollback fixture');}
ck(cms_component_block_values('dep-right',$db)['shift']===0&&cms_language_settings_snapshot($db)['digest']==='en','Atomic settings rollback');
$apply($review(),$rest);
ck(cms_language_settings_snapshot($db)===['default'=>'de','digest'=>'fr'],'Core setting applied without site language reset');
ck($run('dep-top')===['unsigned'=>'45.0000000000','signed'=>'45.0000000000'],'Nested block API inherits same configuration snapshot');
$p=$review();ck(!array_filter($p['actions'],static fn($a)=>$a['kind']==='setting'),'Idempotent reapplication');
ck($queue()===$rows,'Queue remains identical');
$composition=cms_core_composition_review('fixture-theme');
ck($composition['state']==='source-candidate'&&count($composition['component_settings'])===4,'Composition includes settings contract review');
cms_transaction($db,static function(PDO $db):void {
    $records=cms_component_block_records($db);$records['dep-left']['version']=2;
    cms_store_write_inside($db,cms_component_block_address(),json_encode(['format'=>1,'blocks'=>$records],JSON_THROW_ON_ERROR));
});
denied(fn()=>cms_core_site_blocks_preflight($db,cms_module_installation_packages()),'Upgrade preflight rejects stale settings version');
denied(fn()=> $run('dep-left'),'Runtime rejects stale settings version');
cms_transaction($db,static function(PDO $db):void {
    $records=cms_component_block_records($db);$records['dep-left']['version']=1;$records['geometry']=['version'=>1,'values'=>['invented'=>true]];
    cms_store_write_inside($db,cms_component_block_address(),json_encode(['format'=>1,'blocks'=>$records],JSON_THROW_ON_ERROR));
});
denied(fn()=>cms_core_site_blocks_preflight($db,cms_module_installation_packages()),'Removed active settings declaration denied before update');
$empty=$make();$manual=sps_install_choice(['mode'=>'manual']);
cms_transaction($empty,static fn(PDO $db)=>sps_install_components_inside($db,$manual,$origin));
$p=cms_transaction($empty,static fn(PDO $db)=>cms_theme_reconfigure_review($db,'fixture-theme',$origin,'en'));
ck($p['actions']['setting:block:dep-left:shift']['requires']===['block:dep-left'],'Block setting requires activation');
ck($p['actions']['setting:module:news-digest:sort_order']['requires']===['module:news-digest'],'Module setting requires activation');
denied(fn()=>cms_theme_reconfigure_choose($p,['setting:module:news-digest:sort_order']),'Cannot apply settings to inactive component');
ck(cms_core_site_block_selection($empty)===[],'Neutral composition unaffected');
echo "COMPONENT_SETTINGS_FIXTURE=PASS checks=$n\n";
