<?php
if (PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/core/module-catalog.php';
require_once dirname(__DIR__).'/system/core/services.php';
require_once dirname(__DIR__).'/system/core/locale.php';
function astro_contract_check($ok,$msg): void {if(!$ok) throw new LogicException($msg);}
$root=dirname(__DIR__);
$p=cms_module_package('astro-calculations');
astro_contract_check($p['storage']==='sql'&&$p['group']==='services'&&$p['requires']===[],'Independent manifest');
$d=cms_module_extension_definition($p);
astro_contract_check($d['optional']&&!cms_module_requested_state($d,[],'astro-calculations'),'Disabled by default');
astro_contract_check($p['provides_operations']['calculate']['access']==='owner'&&$p['provides_operations']['calculate']['effect']==='read','Owner-only calculation');
astro_contract_check(!isset($p['public_routes'])&&$p['block']===true,'Account placement, no public document endpoints');
astro_contract_check($p['permissions']===['interact','candidate_calculate'],'Separate candidate and archive permissions');
astro_contract_check($p['provides_operations']['profile_archive']['access']==='account'&&$p['provides_operations']['profile_archive']['permission']==='interact','Private account summary');
astro_contract_check($p['provides_operations']['solar_strength']['access']==='account'&&$p['provides_operations']['solar_strength']['permission']==='candidate_calculate'&&
    $p['provides_operations']['solar_strength']['effect']==='read'&&!isset($p['provides_operations']['solar_strength']['ai_licensed']),'Explicit private solar-strength calculation');
astro_contract_check($p['profile_sections']['charts']['operation']==='profile_archive','Core profile surface');
astro_contract_check($p['data_requests']['page.render']===['module.placement.render'],'Core-owned placement context');
foreach(['astro_create','astro_rename','astro_delete'] as $action)
    astro_contract_check($p['function_actions'][$action]==='workspace','Action tied to visible workspace');
astro_contract_check(is_file($root.'/templates/veda/modules/astro-calculations/block.php'),'Veda theme override');
astro_contract_check(!is_file($root.'/templates/admin/modules/astro-calculations/visualizations.php'),'One shared visualization partial');
astro_contract_check(!in_array('ai',$p['uses'],true),'No model transmission');
astro_contract_check(($p['admin_download']??null)===1&&in_array('rename',$p['writes'],true)&&in_array('delete',$p['writes'],true),'Protected archive controls');
$pin=json_decode(file_get_contents($root.'/system/core/service-blocks/astronomy/provider-pin.json'),true,32,JSON_THROW_ON_ERROR);
astro_contract_check(count($pin['files'])===130&&$pin['commit']==='4fd95e3e67f3cf6cb4a10602785813d88375d3ef','Pinned source');
$config=json_decode(file_get_contents($root.'/templates/veda/template.json'),true,64,JSON_THROW_ON_ERROR)['setup'];
$pages=array_values(array_filter($config['module_pages'],static fn($page)=>$page['module']==='astro-calculations'));
astro_contract_check(count($pages)===1&&$pages[0]['slug']==='astrology'&&$pages[0]['config']['candidate_mode']==='off','Explicit Veda placement without automatic calculation grant');
require_once __DIR__.'/locale-module-contract.php';
foreach(CMS_LOCALE_IDS as $lang)
    astro_contract_check(cms_test_locale_module_contract('astro-calculations',$lang),'Locale slots and shared references '.$lang);
require_once $root.'/system/core/api.php';
astro_contract_check($p['core_blocks']['geometry']===['api'=>1,'min_version'=>'0.1.2']&&
    $p['api_operations']['block.geometry.circular_partition']===1,'Geometry sector dependency pin');
cms_core_block_api_assert_caller('block.geometry.circular_partition',$root.'/modules/astro-calculations/model.php',1);
$rejectSector=static function()use($root):void {
    try {cms_core_block_api_assert_caller('block.geometry.vector_metrics',$root.'/modules/astro-calculations/model.php',1);}
    catch(DomainException $e) {return;}
    throw new LogicException('Undeclared geometry operation allowed');
};
$rejectSector();
foreach(['position'=>['instant','coordinate','civil_day','utc'],'astronomy'=>['identity','ephemeris_sample','angular_sample','solar_altitude','solar_window','solar_period']] as $block=>$ops) {
    astro_contract_check(($p['core_blocks'][$block]??null)===['api'=>1,'min_version'=>($block==='position'?'0.1.2':'0.1.14')],'Exact block pin');
    astro_contract_check(in_array($block,$p['uses'],true),'Declared thematic service');
    foreach($ops as $op) {
        $name='block.'.$block.'.'.$op;
        astro_contract_check(($p['api_operations'][$name]??null)===1,'Pinned operation');
        cms_core_block_api_assert_caller($name,$root.'/modules/astro-calculations/model.php',1);
        astro_contract_check(!isset(cms_core_api_definitions()[$name]['calculation']),'No unreviewed external calculation exposure');
    }
}
astro_contract_check(!function_exists('cms_astrology_varga_sign')&&!function_exists('cms_position_instant')&&!class_exists('CmsAstronomyCandidate',false),'Lazy provider loading');
$reject=static function(callable $fn):void {
    try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}
    throw new LogicException('Expected block rejection');
};
$contract=cms_core_service_blocks()['astrology'];
astro_contract_check(count($contract['operations'])===49&&
    $p['core_blocks']['astrology']===['api'=>1,'min_version'=>'0.1.21']&&
    in_array('astrology',$p['uses'],true),'Independent selectable Astrology block');
astro_contract_check(!function_exists('cms_astrology_varga_sign'),'Catalogue discovery does not execute Astrology');
foreach($contract['operations'] as $name=>$spec) {
    if (in_array($name,['scene_frame','scene_houses','western_figure','sidereal_figure','interpretation_guide'],true)) {
        $reject(fn()=>cms_core_block_api_assert_caller('block.astrology.'.$name,$root.'/modules/astro-calculations/model.php',1));
        continue;
    }
    $def=cms_core_api_definitions()['block.astrology.'.$name];
    astro_contract_check(($p['api_operations']['block.astrology.'.$name]??null)===$spec['version']&&
        $def['block_owner']==='astrology'&&$def['version']===$spec['version']&&
        !isset($def['calculation'],$def['transport'],$def['ai_public'],$def['ai_account']),
        'Shared typed operation without remote execution grant');
    cms_core_block_api_assert_caller('block.astrology.'.$name,$root.'/modules/astro-calculations/model.php',1);
}
foreach($contract['dependencies'] as $id=>$pin) foreach($pin['operations'] as $op=>$version)
    cms_core_block_api_assert_caller('block.'.$id.'.'.$op,$root.'/system/core/service-blocks/astrology/bala-kernel.php',$version);
$reject(fn()=>cms_core_block_api_assert_caller('block.astrology.divisions',$root.'/modules/veda/model.php',1));
$reject(fn()=>cms_core_block_api_assert_caller('block.geometry.normalize',$root.'/system/core/service-blocks/astrology/bala-kernel.php',1));
function astro_contract_traditional(string $name,array $input,$context=null,int $version=1): array {
    return cms_core_api_call('block.astrology.'.$name,$input,$context,$version);
}
function astro_contract_batch(string $name,array $rows): array {
    return cms_core_api_read_many('block.astrology.'.$name,$rows);
}
if(($argv[1]??'')==='unavailable') {
    $block=$argv[2]??'';
    $ops=['position'=>['block.position.coordinate',['kind'=>'latitude','value'=>'90']],
        'astronomy'=>['block.astronomy.identity',[]],
        'astrology'=>['block.astrology.divisions',[]]];
    if(!isset($ops[$block])) throw new InvalidArgumentException('Unknown shared block.');
    [$name,$in]=$ops[$block];
    $reject(fn()=>cms_core_api_call($name,$in,null,1));
    if($block==='position') {
        $reject(fn()=>cms_core_api_call('block.position.coordinate_exact',['kind'=>'longitude','value'=>'0','encoding'=>'binary64'],null,1));
        astro_contract_check(cms_core_service_block_state('astronomy')==='dependency_unavailable'&&
            cms_core_service_block_state('astrology')==='dependency_unavailable','Position dependencies fail closed');
        $reject(fn()=>cms_core_api_call('block.astronomy.identity',[],null,1));
        $reject(fn()=>astro_contract_traditional('bala_nathonatha',['body'=>'sun','jd_ut1'=>'2451545','geographic_longitude'=>'0']));
    }
    echo "ASTRO_BLOCK_UNAVAILABLE=PASS\n";exit;
}
$r=cms_core_api_call('block.position.coordinate',['kind'=>'latitude','value'=>'90'],null,1);
astro_contract_check($r===['value'=>'90.00000000'],'Position accepts a geographic pole; chart policy rejects separately');
$reject(fn()=>cms_core_api_call('block.position.coordinate',['kind'=>'latitude','value'=>'91']));
$reject(fn()=>cms_core_api_call('block.position.coordinate',['kind'=>'height','value'=>'1']));
// Exact transport shares position's geographic validation, with explicit
// lexical mode. The old decimal8 display contract is unchanged.
$exactCoordinate=static fn(string $kind,string $raw,string $encoding='binary64'):array=>
    cms_core_api_call('block.position.coordinate_exact',['kind'=>$kind,'value'=>$raw,'encoding'=>$encoding],null,1);
$coordCases=0;
foreach(['latitude'=>90.0,'longitude'=>180.0] as $kind=>$limit) {
    foreach([0.0,-0.0,0.1,-0.1,5e-324,-5e-324,1e-300,-1e-300,1.2345678901234567,
        -1.2345678901234567,$limit,-$limit,$limit-0.0000000000001,-$limit+0.0000000000001] as $v) {
        $r=$exactCoordinate($kind,sprintf('%.17H',$v));
        astro_contract_check(pack('E',(float)$r['value'])===pack('E',$v),'Exact geographic binary64 transport');
        ++$coordCases;
    }
    foreach(['0','-0','+0','1.12345678','-1.00000001',(string)(int)$limit,'-'.(string)(int)$limit] as $raw) {
        $r=$exactCoordinate($kind,$raw,'decimal8');
        astro_contract_check(pack('E',(float)$r['value'])===pack('E',(float)$raw),'Old astronomy decimal8 input preserved');
        $legacy=cms_core_api_call('block.position.coordinate',['kind'=>$kind,'value'=>$raw]);
        astro_contract_check($legacy['value']===number_format((float)$raw==0.0?0.0:(float)$raw,8,'.',''),'Existing position display unchanged');
        ++$coordCases;
    }
    foreach(['NaN','INF','-INF','1e309','1e-999','1e-324',' 1','1 ','01','1,2','1e','0x1','1.2.3',str_repeat('9',41),
        sprintf('%.17H',$limit+0.0000000000001),sprintf('%.17H',-$limit-0.0000000000001)] as $raw)
        $reject(fn()=>$exactCoordinate($kind,$raw));
    foreach(['1e0','1.123456789','90.000000001','-1e-10',' 1','01'] as $raw)
        $reject(fn()=>$exactCoordinate($kind,$raw,'decimal8'));
}
$reject(fn()=>$exactCoordinate('height','0'));
$reject(fn()=>$exactCoordinate('latitude','0','auto'));
$reject(fn()=>cms_core_api_call('block.position.coordinate_exact',['kind'=>'latitude','value'=>0,'encoding'=>'binary64']));
$reject(fn()=>cms_core_api_call('block.position.coordinate_exact',['kind'=>'latitude','value'=>'0','encoding'=>'binary64'],null,2));
astro_contract_check(cms_core_api_call('block.position.coordinate',['kind'=>'longitude','value'=>'-0'])===['value'=>'0.00000000'],'Legacy negative-zero canonicalization');
$id='astronomy';
$posPin=cms_core_service_blocks()[$id]['dependencies']['position'];
astro_contract_check(($posPin['operations']['coordinate_exact']??null)===1,'Astronomy exact coordinate dependency');
cms_core_block_api_assert_caller('block.position.coordinate_exact',$root.'/system/core/service-blocks/astronomy/service.php',1);
cms_core_block_api_assert_caller('block.position.coordinate_exact',$root.'/system/core/service-blocks/astrology/bala-kernel.php',1);
$reject(fn()=>cms_core_block_api_assert_caller('block.position.coordinate_exact',$root.'/modules/astro-calendar/model.php',1));
astro_contract_check(!isset(cms_core_api_definitions()['block.position.coordinate_exact']['calculation']),'Exact coordinate not an automatic external operation');
echo "POSITION_COORDINATE_TRANSPORT=PASS cases=".$coordCases."\n";

astro_contract_check(cms_core_api_call('block.position.utc',['utc'=>'1970-01-01T00:00:00Z'],null,1)===['timestamp'=>0],'UTC epoch');
$reject(fn()=>cms_core_api_call('block.position.utc',['utc'=>'2024-02-30T00:00:00Z'],null,1));
$reject(fn()=>cms_core_api_call('block.position.utc',['utc'=>'2024-01-01T00:00:60Z'],null,1));
$one=astro_contract_traditional('varga_sign',['longitude'=>'14.9999999999','division'=>2],null,1);
$two=astro_contract_traditional('varga_table',['longitudes'=>['14.9999999999','15.0000000000']],null,1);
astro_contract_check($one['sign']===5&&$two['rows'][0]['signs'][1]['sign']===5&&$two['rows'][1]['signs'][1]['sign']===4&&count($two['divisions'])===16,'Scalar and batch preserve exact boundary');
$reject(fn()=>astro_contract_traditional('varga_sign',['longitude'=>'360.0000000000','division'=>2]));
$reject(fn()=>astro_contract_traditional('varga_sign',['longitude'=>'0.0000000000','division'=>5]));
$reject(fn()=>astro_contract_traditional('varga_table',['longitudes'=>array_fill(0,129,'0.0000000000')]));
require __DIR__.'/astro-calculations-contract-methods.php';
require __DIR__.'/astro-calculations-contract-periods.php';
