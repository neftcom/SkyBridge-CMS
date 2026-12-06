<?php
if(PHP_SAPI!=='cli') exit(2);
define('DR',dirname(__DIR__));
require DR.'/system/core/module-attach.php';
require DR.'/system/core/db-update.php';
require DR.'/system/classes/Module.dat';
function install_block_check(bool $ok,string $label): void {if(!$ok) throw new LogicException($label);}
function install_block_reject(callable $fn,string $part): void {
    try {$fn();}catch(InvalidArgumentException|DomainException|RuntimeException $e) {
        install_block_check(str_contains($e->getMessage(),$part),'Expected '.$part.'; got '.$e->getMessage());return;
    }
    throw new LogicException('Expected rejection: '.$part);
}
$mode=$argv[1]??'ready';
$native=cms_sqlite_supported(cms_sqlite_version());
if($native) $db=cms_db();
else {
    // Same production DDL, manifest validation, ZIP inspection, staged
    // schema preparation and update planner. No changed runtime constants.
    // The full hosting/attach transaction is not qualified on this runner.
    $db=cms_db_connect(':memory:');
    cms_transaction($db,static fn(PDO $db)=>cms_core_install_inside($db));
    echo 'CORE_BLOCK_INSTALLATION_FIXTURE_SQLITE='.cms_sqlite_version().'; TARGET='.CMS_SQLITE_TARGET.PHP_EOL;
}
$id='block-install-fixture';
$m=['id'=>$id,'api'=>1,'schema_version'=>1,'version'=>'1.0.0','storage'=>'none','requires'=>[],
    'title'=>'Core block fixture','description'=>'Typed block consumer','group'=>'services','admin'=>true,
    'uses'=>['geometry'],'core_blocks'=>['geometry'=>['api'=>1,'min_version'=>'0.1.0']],
    'api_operations'=>['block.geometry.normalize'=>1]];
$pin=$m['core_blocks'];
$p=cms_module_manifest_validate($m,$id);
install_block_check($p['core_blocks']===$pin,'Pin survives manifest validation');
install_block_reject(fn()=>cms_module_manifest_validate(array_diff_key($m,['core_blocks'=>true]),$id),'core_blocks pin');
install_block_reject(fn()=>cms_module_manifest_validate(array_replace($m,['uses'=>[]]),$id),'core_blocks pin');
install_block_reject(fn()=>cms_module_manifest_validate(array_replace($m,['core_blocks'=>['geometry'=>['api'=>1,'min_version'=>'latest']]]),$id),'Invalid thematic block version');
install_block_reject(fn()=>cms_module_manifest_validate(array_replace($m,['api_operations'=>['block.geometry.normalize'=>2]]),$id),'Incompatible core API');
$wrongApi=array_replace($m,['core_blocks'=>['geometry'=>['api'=>2,'min_version'=>'0.1.0']]]);
$wrongRelease=array_replace($m,['core_blocks'=>['geometry'=>['api'=>1,'min_version'=>'99.0.0']]]);
install_block_reject(fn()=>cms_core_require_module_blocks(cms_module_manifest_validate($wrongApi,$id)),'api_mismatch');
install_block_reject(fn()=>cms_core_require_module_blocks(cms_module_manifest_validate($wrongRelease,$id)),'version_mismatch');
$registry=Module::registry();
$makeZip=static function(array $manifest):string {
    $path=DR.'/data/private/'.bin2hex(random_bytes(12)).'.zip';$z=new ZipArchive();
    if($z->open($path,ZipArchive::CREATE|ZipArchive::EXCL)!==true) throw new RuntimeException('Fixture ZIP unavailable');
    $root='modules/'.$manifest['id'].'/';
    $z->addFromString($root.'module.json',json_encode($manifest,JSON_THROW_ON_ERROR));
    $z->addFromString($root.'admin.php','<?php throw new LogicException("Module code must not execute during installation");');
    $z->close();return $path;
};
$before=$db->query('SELECT count(*) FROM core_module_schema')->fetchColumn();
$zip=$makeZip($m);
try {
    if($mode!=='ready') {
        install_block_check(in_array($mode,['missing','disabled'],true),'Known test mode');
        install_block_reject(fn()=>cms_module_zip_review($db,$zip,$registry),$mode);
        install_block_reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_one($db,$p,false)),$mode);
        install_block_reject(fn()=>cms_db_update_plan($db),$mode==='missing'?'unavailable':'disabled');
        install_block_check($db->query('SELECT count(*) FROM core_module_schema')->fetchColumn()===$before&&
            cms_module_installed($db,$id)===null&&!is_dir(DR.'/modules/'.$id),'No module schema or code writes');
        install_block_check(!function_exists('cms_geometry_angle'),'No block code executed');
        echo "CORE_BLOCK_INSTALLATION_".strtoupper($mode)."=PASS\n";exit;
    }
    $review=cms_module_zip_review($db,$zip,$registry);
    install_block_check($review['core_blocks']['geometry']['state']==='ready','ZIP review checks block');
    install_block_check($review['core_blocks']['geometry']['operations']['block.geometry.normalize']['actual']===1,'ZIP review records API version');
    $plan=cms_db_update_plan($db);
    install_block_check(isset($plan['core_blocks']['blocks']['geometry']['files']['system/core/service-blocks/geometry/api.php']),
        'Full update plan pins block files');
    install_block_check($plan['core_blocks']['modules']['geometry-consumer-fixture']['geometry']['state']==='ready','Full plan checks unactivated consumer');
    $blockFile=DR.'/system/core/service-blocks/geometry/api.php';
    $original=file_get_contents($blockFile);
    try {
        file_put_contents($blockFile,$original."\n// Plan digest mutation fixture\n");
        install_block_check(cms_db_update_plan($db)['id']!==$plan['id'],'Block bytes are bound to update plan');
    } finally {file_put_contents($blockFile,$original);}
    $bad=$makeZip($wrongRelease);
    try {install_block_reject(fn()=>cms_module_zip_review($db,$bad,$registry),'version_mismatch');}
    finally {unlink($bad);}
    install_block_check(cms_module_installed($db,$id)===null,'Review did not install');
    if($native) {
        putenv('SKYBRIDGE_MODULE_PINS='.json_encode([$id=>$review['sha256']],JSON_THROW_ON_ERROR));
        $receipt=cms_module_zip_attach($db,$zip,cms_module_zip_offer($review));
        install_block_check($receipt['id']===$id&&cms_module_installed($db,$id)!==null&&is_file(DR.'/modules/'.$id.'/admin.php'),'Compatible ZIP installed');
        echo "CORE_BLOCK_INSTALLATION_NATIVE_ATTACH=PASS\n";
    } else {
        $job=sps_private_area('module-packages').'/'.bin2hex(random_bytes(16));
        if(!mkdir($job.'/new',0700,true)) throw new RuntimeException('Cannot stage fixture ZIP');
        try {
            cms_module_zip_unpack($zip,$review['files'],$job.'/new');
            $stage=$job.'/new/modules/'.$id;
            $checked=cms_module_zip_check_schema($db,$review,$stage);
            cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_one($db,$checked['package'],true,$stage));
            install_block_check(cms_module_installed($db,$id)!==null&&!is_dir(DR.'/modules/'.$id),'Compatible staged schema, no live attachment');
            echo "CORE_BLOCK_INSTALLATION_NATIVE_ATTACH=BLOCKED SQLite target not met\n";
        } finally {cms_module_zip_cleanup($job);}
    }
    install_block_check(!function_exists('cms_geometry_angle'),'Install did not load thematic code');
    echo "CORE_BLOCK_INSTALLATION_READY=PASS\n";
} finally {if(is_file($zip)) unlink($zip);}
