<?php
if(PHP_SAPI!=='cli') exit(2);
$fixtureRoot=dirname(__DIR__);
if(($argv[1]??'')==='open'&&isset($argv[2])) {
    $fixtureRoot=realpath($argv[2]);
    if($fixtureRoot===false||!is_dir($fixtureRoot)) throw new InvalidArgumentException('Invalid staged runtime path.');
}
define('DR',$fixtureRoot);
require DR.'/system/core/calculations.php';
require_once DR.'/system/core/mobile-api.php';
require_once DR.'/system/install-site.php';
$n=0;function ck($ok,string $label): void {global $n;if(!$ok)throw new LogicException($label);++$n;}
function denied(callable $fn,string $label): void {
    try {$fn();}catch(DomainException|InvalidArgumentException $e){ck(true,$label);return;}
    throw new LogicException('Expected refusal: '.$label);
}
$db=cms_db_connect(':memory:');cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
$tx=static fn(callable $fn)=>cms_transaction($db,$fn);
$origin='https://neutral.example.test';$now=time();$secret=str_repeat('c',64);
$GLOBALS['cms_host']=['origin'=>$origin,'primary'=>true];$_COOKIE['__Host-cms_user']=$secret;
cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'actor','actor@example.test','fixture-password',1,?)",[$now]);
cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',[hash('sha256',$secret),1,$origin,$now+600]);
$ctx=CmsCoreApiContext::session($db,$origin);
if(($argv[1]??'')==='consumer') {
    $id='calculation-consumer-fixture';
    $plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry'],'modules'=>[$id]]);
    $tx(fn(PDO $db)=>sps_install_components_inside($db,$plan,$origin));
    $calls=require DR.'/modules/'.$id.'/calls.php';
    $good=['operation'=>'block.geometry.normalize','operation_version'=>1,'inputs'=>[['degrees'=>'-30']]];
    $bad=['operation'=>'block.geometry.separation','operation_version'=>1,'inputs'=>[['longitude_a'=>'0','latitude_a'=>'0','longitude_b'=>'1','latitude_b'=>'1']]];
    $out=$calls['scalar']($ctx,$good);
    ck($out['results'][0]['result']['signed']==='-30.0000000000','Declared module operation');
    ck($calls['batch']($ctx,$good)===$out,'Batch uses same declared operation');
    ck($calls['plan']($ctx,$good)['results']['calculation.run'][0]===$out,'Flat plan');
    ck($calls['graph']($ctx,$good)['results'][0]['run']===$out,'Read graph');
    foreach(['scalar','batch','plan','graph'] as $name) denied(fn()=> $calls[$name]($ctx,$bad),'Undeclared target '.$name);
    denied(fn()=> $calls['direct']($db),'Cannot bypass typed dispatcher');
    denied(fn()=> $calls['catalog']($ctx),'Module cannot obtain undeclared catalogue');
    denied(fn()=>cms_calculation_assert_api_caller('calculation.run',$good,DR.'/modules/text-library/model.php'),'Existing unpinned module denied');
    denied(fn()=>cms_calculation_assert_api_caller('calculation.run',$good,DR.'/system/core/service-blocks/geometry/api.php'),'Pure block cannot submit');
    echo "CALCULATION_CONSUMER_BOUNDARY=PASS checks=$n\n";exit;
}
$open=($argv[1]??'')==='open';
if($open) {
    ck(array_keys(cms_core_service_blocks())===['geometry','position','astronomy','astrology']&&cms_core_service_block_selection()===['geometry','position','astronomy','astrology']&&
        cms_core_service_block_code_state('geometry')==='ready','Open edition retains all common technical providers');
    ck(sps_install_choice(['mode'=>'manual'])['selection']['blocks']===[],'Optional deployment does not force site activation');
} else {
    ck(cms_core_service_blocks()===[]&&cms_core_service_block_selection()===[]&&!is_dir(DR.'/system/core/service-blocks'),'Zero-provider autonomy fixture');
}
ck(array_keys(cms_theme_setup_catalogue())===['base-minimal'],'Neutral theme only');
$packages=cms_module_installation_packages();
$expected=['ai-chat','avatars','contact-inbox','feeds','max','news-digest','payments','site-diagnostics','sitemap','telegram','text-library'];
$actual=array_keys(array_filter($packages,static fn($p)=>($p['storage']??null)!=='core'));sort($actual,SORT_STRING);
ck($actual===$expected,'Exactly the approved open applications');
$plan=cms_core_distribution_block_preflight($packages);
ck(array_keys($plan['blocks'])===($open?['astrology','astronomy','geometry','position']:[])&&$plan['modules']===[],'Distribution includes approved providers, universal modules require no excluded provider');
$choice=sps_install_choice(['mode'=>'manual','blocks'=>$open?['geometry','position','astronomy','astrology']:[],'modules'=>['text-library','news-digest'],'component_settings'=>[
    'core:language'=>['version'=>1,'values'=>['digest'=>'en']],
    'module:news-digest'=>['version'=>1,'values'=>['sort_order'=>'newest']]
]]);
$tx(fn(PDO $db)=>sps_install_components_inside($db,$choice,$origin));
ck(cms_core_site_blocks_preflight($db,$packages)===($open?['geometry','position','astronomy','astrology']:[]),'Exact site composition fixture');
ck(cms_module_installed($db,'text-library')!==null&&sps_digest_header($db)['sort_order']==='newest','Universal module setup and settings');
$catalog=cms_core_api_call('calculation.catalog',[],$ctx,1);
$input=['operation'=>'block.geometry.normalize','operation_version'=>1,'inputs'=>[['degrees'=>'-30']]];
if($open) {
    ck(count($catalog['operations'])===3&&cms_mobile_calculations_available($db),'Open CMS exposes same calculation operations');
    $result=cms_core_api_call('calculation.run',$input,$ctx,1);
    ck($result['results'][0]['result']['signed']==='-30.0000000000','Open CMS runs unmodified geometry provider');
    $names=array_filter(array_keys(cms_core_api_definitions()),static fn($name)=>str_starts_with($name,'module.')&&$name!=='module.placement.render');
    ck(!array_filter($names,static fn($name)=>!in_array(explode('.',$name)[1],$expected,true)),'Only approved application API namespaces');
} else {
    ck($catalog===['operations'=>[]]&&!cms_mobile_calculations_available($db),'Universal service exists with no algorithms');
    ck(!array_filter(array_keys(cms_core_api_definitions()),static fn($name)=>str_starts_with($name,'block.')),'No provider API exports');
    denied(fn()=>cms_core_api_call('calculation.run',$input,$ctx,1),'Unavailable operation rejected');
}
$sys=$tx(fn(PDO $db)=>cms_scheduler_system_ensure_inside($db,'system.recover',60,$now));
$c=$tx(fn(PDO $db)=>cms_scheduler_claim($db,time(),60));
ck($c['job_id']===$sys['job_id']&&cms_scheduler_system_run_claim($db,$c['job_id'],$c['lease_token'],static fn()=>['more'=>false,'result'=>['outcome'=>'fixture']])==='completed','Shared scheduler works in either composition');
ck(cms_db_integrity($db,true)!==false,'Neutral database integrity');
echo ($open?'CALCULATION_OPEN_CMS_FIXTURE':'CALCULATION_NEUTRAL_CORE_FIXTURE')."=PASS checks=$n\n";
