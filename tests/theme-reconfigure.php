<?php
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/core/theme-reconfigure.php';
function recipe_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function recipe_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}throw new LogicException('Expected recipe rejection.');}
$origin='https://setup.example.test';$language='en';
if(($argv[1]??'')==='native') {
    // Must run in a clean, disposable distribution with the target runtime.
    if(!cms_sqlite_supported(cms_sqlite_version())||cms_db_exists()) throw new RuntimeException('Clean target runtime required.');
    $choice=['mode'=>'manual','modules'=>['text-library'],'module_pages'=>[
        ['module'=>'text-library','slug'=>'library','title'=>'My library','config'=>['size'=>30,'collection'=>'my-books']]]];
    sps_install_site(DR,'Fixture','owner@example.test',$origin,'fixture-'.bin2hex(random_bytes(12)),null,$choice);
    $db=cms_db();$GLOBALS['Config']=(object)cms_site_config($db);
    $page=cms_theme_reconfigure_page($db,'library');
    $before=cms_query($db,'SELECT * FROM core_page_blocks WHERE page_uid=?',[$page['uid']])->fetch();
    $plan=cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_review($db,'fixture-theme',$origin,$language));
    recipe_check($plan['actions']['placement:library']['kind']==='placement','Existing placement reviewed');
    // Each competing lock must return a typed conflict before a checkpoint
    // or DB change, and the next retry must be able to take the whole chain.
    require_once DR.'/system/content-backup.php';
    $backups=sps_private_area('core-backups');
    $inventory=glob($backups.'/*.sqlite3')?:[];
    $locks=[
        fn()=>sps_storage_lock(sps_private_area('core').'/schema.lock',true),
        fn()=>sps_backup_lock(false),
        fn()=>sps_backup_lock(true),
        fn()=>sps_storage_lock(sps_data_path('config/module-state.lock'),true),
    ];
    foreach($locks as $hold) {
        $busy=$hold();
        try {
            $blocked=false;
            try {cms_theme_reconfigure_apply($db,'fixture-theme',$origin,$language,$plan['stamp'],['placement:library','block:geometry','section:news']);}
            catch(CmsThemeReconfigureBusy $e){$blocked=true;}
            recipe_check($blocked,'Competing operation must return a typed busy conflict');
            recipe_check((glob($backups.'/*.sqlite3')?:[])===$inventory,'Conflict creates no checkpoint');
            recipe_check(!$db->inTransaction(),'Conflict leaves no transaction');
        } finally {fclose($busy);}
        recipe_check(cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_review($db,'fixture-theme',$origin,$language))['stamp']===$plan['stamp'],'No mutation after contention');
    }
    echo "THEME_RECONFIGURE_LOCKS=PASS cases=4\\n";
    $receipt=cms_theme_reconfigure_apply($db,'fixture-theme',$origin,$language,$plan['stamp'],['placement:library','block:geometry','section:news']);
    recipe_check(count($receipt['applied'])===3&&is_file(sps_private_area('core-backups').'/'.$receipt['backup']),'Verified checkpoint and selected apply');
    $after=cms_query($db,'SELECT * FROM core_page_blocks WHERE id=?',[$before['id']])->fetch();
    $config=json_decode($after['config_json'],true,32,JSON_THROW_ON_ERROR);
    recipe_check($config['size']===20&&str_contains($config['collection_labels'],'books|')&&(int)$after['revision']===(int)$before['revision']+1,'Actual placement updated');
    recipe_check(cms_theme_reconfigure_page($db,'library')===$page&&$before['enabled']===$after['enabled']&&$before['scope_key']===$after['scope_key'],'Page and visibility unchanged');
    recipe_check(cms_query($db,"SELECT preset FROM core_site_sections WHERE route_path='/knowledge'")->fetchColumn()==='news','New section created');
    recipe_check(cms_site_config($db)['template']==='base-minimal'&&cms_core_site_block_selection($db)===['geometry'],'Theme unchanged, block selected');
    recipe_reject(fn()=>cms_theme_reconfigure_apply($db,'fixture-theme',$origin,$language,$plan['stamp'],['placement:library']));
    $again=cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_review($db,'fixture-theme',$origin,$language));
    recipe_check(in_array('placement:library',$again['unchanged'],true)&&in_array('section:news',$again['unchanged'],true),'Reapplication idempotent');
    echo "THEME_RECONFIGURE_NATIVE=PASS\n";exit;
}
$db=cms_db_connect(':memory:');
cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$manual=sps_install_choice(['mode'=>'manual']);
cms_transaction($db,static fn(PDO $db)=>sps_install_components_inside($db,$manual,$origin));
$review=static fn()=>cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_review($db,'fixture-theme',$origin,$language));
$initial=$review();
recipe_check(isset($initial['actions']['block:geometry'],$initial['actions']['module:text-library'],$initial['actions']['section:news'],$initial['actions']['placement:library']),'Additive review');
recipe_check($initial['actions']['placement:library']['requires']===['module:text-library'],'Module dependency');
recipe_check(!isset($initial['actions']['module:geometry-consumer-fixture']),'Candidate not auto-activated');
recipe_check($initial['stamp']===$review()['stamp']&&cms_core_site_block_selection($db)===[],'Deterministic read-only review');
recipe_reject(fn()=>cms_theme_reconfigure_choose($initial,['placement:library']));
recipe_reject(fn()=>cms_theme_reconfigure_choose($initial,['block:geometry','block:geometry']));
recipe_reject(fn()=>cms_theme_reconfigure_choose($initial,['module:geometry-consumer-fixture']));
$apply=static fn($plan,$ids)=>cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_inside($db,'fixture-theme',$origin,$language,$plan['stamp'],$ids));
recipe_check($apply($initial,['module:text-library','block:geometry'])===['block:geometry','module:text-library'],'Server-owned execution order');
recipe_check(cms_core_site_block_selection($db)===['geometry']&&cms_module_installed($db,'text-library')!==null,'Selected components prepared');
recipe_check(cms_theme_reconfigure_state($db)['text-library']===true&&cms_theme_reconfigure_state($db)['geometry-consumer-fixture']===false,'Unselected modules untouched');
recipe_reject(fn()=>$apply($initial,['section:news']));
$next=$review();
recipe_check(in_array('module:text-library',$next['unchanged'],true)&&in_array('block:geometry',$next['unchanged'],true),'Component idempotence');
recipe_check($next['actions']['placement:library']['requires']===[],'Existing activation recognized');
$uid=cms_transaction($db,static fn(PDO $db)=>cms_site_builder_create_page($db,'library','Existing unrelated page',1));
$conflict=$review();
recipe_check(($conflict['conflicts']['placement:library']??null)==='ambiguous'&&!isset($conflict['actions']['placement:library']),'No takeover of unrelated page');
recipe_reject(fn()=>cms_theme_reconfigure_choose($conflict,['placement:library']));
$block=cms_transaction($db,static fn(PDO $db)=>cms_placement_store_inside($db,$uid,'text-library',0,0,
    ['scope_key'=>'','position'=>5,'config'=>['title'=>'My library','size'=>30,'collection'=>'','local_marker'=>'keep'],'enabled'=>0]));
$existing=$review();$action=$existing['actions']['placement:library'];
recipe_check($action['kind']==='placement'&&$action['row']['id']===$block&&$action['row']['enabled']===0&&$action['row']['position']===5,'Unique target and placement identity');
recipe_check($action['changes']['size']===20&&$action['preserve']['local_marker']==='keep','Merge only declared settings');
cms_transaction($db,static fn(PDO $db)=>cms_placement_store_inside($db,$uid,'text-library',$block,1,['position'=>6]));
recipe_check($existing['stamp']!==$review()['stamp'],'Concurrent placement revision invalidates plan');
recipe_reject(fn()=>$apply($existing,['placement:library']));
$neutral=cms_theme_reconfigure_review($db,'base-minimal',$origin,$language);
recipe_check(!$neutral['actions']&&cms_core_site_block_selection($db)===['geometry'],'Neutral recipe does not remove existing components');
recipe_check(cms_theme_reconfigure_state($db)['text-library']===true,'Module retained');
echo "THEME_RECONFIGURE_PLAN_AND_COMPONENTS_FIXTURE=PASS\n";
