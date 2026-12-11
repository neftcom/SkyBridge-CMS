<?php
// Runs only inside the disposable distribution prepared by the Python driver.
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/core/theme-reconfigure.php';
require_once DR.'/system/core/api.php';
$n=0;function dep_check($ok,string $label): void {global $n;if(!$ok)throw new LogicException($label);++$n;}
function dep_reject(callable $fn,string $label): void {
    try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){dep_check(true,$label);return;}
    throw new LogicException('Expected refusal: '.$label);
}
$mode=$argv[1]??'ready';
$known=cms_core_service_blocks();$selected=cms_core_service_block_selection();
$roots=['dep-top'];$closure=['geometry','dep-left','dep-right','dep-top'];
dep_check(cms_core_service_block_order($roots)===$closure,'Diamond order and de-duplication');
dep_check(!function_exists('cms_geometry_angle')&&!function_exists('dep_top_fixture_marker'),'Catalogue is data only');
$package=['id'=>'consumer','uses'=>['dep-top'],'core_blocks'=>['dep-top'=>['api'=>1,'min_version'=>'1.0.0']],'api_operations'=>['block.dep-top.run'=>1]];
$report=cms_core_service_block_report($roots,$selected);
$module=cms_core_module_block_report($package,$selected)['dep-top'];
dep_check(array_keys($module['dependencies'])===['geometry','dep-left','dep-right'],'Transitive module diagnostic');
$expectedMembers=[];
foreach($closure as $id) {
    $dir='system/core/service-blocks/'.$id.'/';
    $expectedMembers[]=$dir.'service.php';$expectedMembers[]=$dir.'api.php';
    if (is_file(DR.'/'.$dir.'block.json')) $expectedMembers[]=$dir.'block.json';
    foreach($known[$id]['sources']??[] as $source) $expectedMembers[]=$dir.$source;
    foreach($known[$id]['assets']??[] as $asset) $expectedMembers[]=$dir.$asset;
}
dep_check(cms_core_service_block_members(['dep-top'])===$expectedMembers&&
    in_array('system/core/service-blocks/geometry/polygon.php',$expectedMembers,true),
    'All declared transitive source members included in module health');
if($mode!=='ready') {
    dep_check($report['dep-top']['state']==='dependency_unavailable','Unavailable dependency blocks top');
    dep_check($report['geometry']['state']===($mode==='disabled'?'disabled':'missing'),'Root reason retained');
    dep_check($module['state']==='dependency_unavailable'&&!cms_core_module_blocks_ready($package,$selected),'Module blocked');
    dep_reject(fn()=>cms_core_service_block_require_selection($selected),'Selection rejected');
    dep_reject(fn()=>cms_core_distribution_block_preflight([]),'Deployment preflight rejected');
    dep_reject(fn()=>cms_core_api_call('block.dep-top.run',['degrees'=>'-30'],null,1),'Read rejected before execution');
    dep_check(!function_exists('dep_top_fixture_marker')&&!function_exists('cms_geometry_angle'),'No unavailable provider executed');
    dep_check(cms_core_service_blocks_ready(['files']),'Unrelated core consumer available');
    echo "CORE_BLOCK_DEPENDENCIES_".strtoupper($mode)."=PASS checks=$n\n";exit;
}
dep_check(cms_core_service_block_require_selection(array_reverse($closure),$selected)===$closure,'Canonical order');
dep_check($module['state']==='ready','Module ready');
dep_reject(fn()=>cms_core_service_block_require_selection(['dep-top']),'Missing dependency selection');
dep_reject(fn()=>cms_core_service_block_require_selection($closure,['dep-top']),'Deployment ceiling');
dep_check(cms_core_service_block_require_selection([])===[],'Neutral empty selection');
$catalog=cms_core_service_block_catalogue();
$bad=$catalog;$bad['format']=1;dep_reject(fn()=>cms_core_service_block_validate($bad),'Historical format refused');
$bad=$catalog;unset($bad['blocks']['dep-left']['dependencies']);dep_reject(fn()=>cms_core_service_block_validate($bad),'Explicit dependency declaration required');
$bad=$catalog;$bad['blocks']['dep-left']['dependencies']['unknown']=$known['dep-left']['dependencies']['geometry'];dep_reject(fn()=>cms_core_service_block_validate($bad),'Unknown dependency');
$bad=$catalog;$bad['blocks']['dep-left']['dependencies']['geometry']['api']=2;dep_reject(fn()=>cms_core_service_block_validate($bad),'API mismatch');
$bad=$catalog;$bad['blocks']['dep-left']['dependencies']['geometry']['min_version']='9.0.0';dep_reject(fn()=>cms_core_service_block_validate($bad),'Release mismatch');
$bad=$catalog;$bad['blocks']['dep-left']['dependencies']['geometry']['operations']['normalize']=2;dep_reject(fn()=>cms_core_service_block_validate($bad),'Operation version mismatch');
$bad=$catalog;$bad['blocks']['dep-left']['dependencies']['geometry']['operations']=['unknown'=>1];dep_reject(fn()=>cms_core_service_block_validate($bad),'Unknown operation');
$bad=$catalog;$bad['blocks']['geometry']['dependencies']['geometry']=$known['dep-left']['dependencies']['geometry'];dep_reject(fn()=>cms_core_service_block_validate($bad),'Self dependency');
$bad=$catalog;$bad['blocks']['geometry']['dependencies']['dep-top']=['api'=>1,'min_version'=>'1.0.0','operations'=>['run'=>1]];dep_reject(fn()=>cms_core_service_block_validate($bad),'Cycle across multiple blocks');
$bad=$catalog;$bad['selected'][]='geometry';dep_reject(fn()=>cms_core_service_block_validate($bad),'Duplicate selection');
$plan=cms_core_distribution_block_preflight([$package['id']=>$package]);
dep_check(!array_diff($closure,array_keys($plan['blocks']))&&isset($plan['blocks']['geometry']['files']['system/core/service-blocks/geometry/api.php']),'Deployment binds complete dependency bytes');
foreach($expectedMembers as $member) {
    $owner=explode('/',$member)[3];
    dep_check(($plan['blocks'][$owner]['files'][$member]??null)===hash_file('sha256',DR.'/'.$member),
        'Deployment binds declared transitive source '.$member);
}
dep_check($plan['blocks']['dep-top']['contract']['dependencies']===$known['dep-top']['dependencies'],'Deployment binds exact dependency pins');
$recipe=cms_theme_setup('fixture-theme');$packages=cms_module_installation_packages();
dep_check(cms_theme_setup_component_plan($recipe,$packages)['blocks']===$closure,'Theme pins applied in dependency order');
$bad=$recipe;unset($bad['core_blocks']['dep-left']);
dep_reject(fn()=>cms_theme_setup_component_plan($bad,$packages),'Theme without transitive dependency denied');
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$origin='https://setup.example.test';
$manual=sps_install_choice(['mode'=>'manual']);
cms_transaction($db,static fn(PDO $db)=>sps_install_components_inside($db,$manual,$origin));
$review=static fn()=>cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_review($db,'fixture-theme',$origin,'en'));
$before=$review();
dep_check($before['actions']['block:dep-top']['requires']===['block:dep-left','block:dep-right'],'Recipe declares direct dependencies');
dep_reject(fn()=>cms_theme_reconfigure_choose($before,['block:dep-top','block:dep-left','block:dep-right']),'Recipe denies missing indirect dependency');
$ids=array_map(static fn($id)=>'block:'.$id,array_reverse($closure));
$applied=cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_inside($db,'fixture-theme',$origin,'en',$before['stamp'],$ids));
dep_check($applied===array_map(static fn($id)=>'block:'.$id,$closure),'Atomic dependency-first recipe apply');
dep_check(cms_core_site_block_selection($db)===$closure,'Persisted closure');
dep_check(!function_exists('dep_top_fixture_marker')&&!function_exists('cms_geometry_angle'),'Setup and preflight never execute providers');
$reviewAfterBlocks=$review();
$action='module:geometry-consumer-fixture';
cms_transaction($db,static fn(PDO $db)=>cms_theme_reconfigure_inside($db,'fixture-theme',$origin,'en',$reviewAfterBlocks['stamp'],[$action]));
dep_check(cms_module_installed($db,'geometry-consumer-fixture')!==null,'Dependent module installed');
dep_check((require DR.'/modules/geometry-consumer-fixture/model.php')===['unsigned'=>'330.0000000000','signed'=>'-30.0000000000'],'Installed module calls packaged block');
$future=$package;
$future['core_blocks']['dep-top']['min_version']='2.0.0';
dep_check(!cms_core_module_blocks_ready($future,$selected),'Unsatisfied minimum version refused');
$ans=cms_core_api_call('block.dep-top.run',['degrees'=>'-30'],null,1);
dep_check($ans===['unsigned'=>'330.0000000000','signed'=>'-30.0000000000'],'Nested scalar, batch and read graph share core API');
$rows=cms_core_api_read_many('block.dep-top.run',[['degrees'=>'180'],['degrees'=>'0']]);
dep_check($rows===[['unsigned'=>'180.0000000000','signed'=>'-180.0000000000'],['unsigned'=>'0.0000000000','signed'=>'0.0000000000']],'Dependency graph batch');
foreach(['undeclared','wrong_version','direct_loader','direct_dispatch','private_call'] as $name)
    dep_reject(fn()=>cms_core_api_call('block.dep-top.'.$name,['degrees'=>'30'],null,1),'Runtime refusal '.$name);
echo "CORE_BLOCK_DEPENDENCIES_READY=PASS checks=$n\n";
