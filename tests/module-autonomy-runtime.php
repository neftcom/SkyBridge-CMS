<?php
// Exercise the real public API entrypoints from a fixture module and a theme
// override, before any provider or database is loaded.
if(PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);$root=sys_get_temp_dir().'/cms-autonomy-'.bin2hex(random_bytes(12));
foreach(['system/core','modules/consumer','templates/base-minimal/modules/consumer'] as $dir) mkdir($root.'/'.$dir,0700,true);
register_shutdown_function(static function() use($root){
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e)
        $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
foreach(['api.php','api-execution.php','api-handlers.php','api-read-plan.php','api-types.php','module-api.php','service-blocks.php','service-block-modules.php','service-block-api.php','component-settings-format.php','calculation-format.php','module-evidence.php'] as $file) copy($source.'/system/core/'.$file,$root.'/system/core/'.$file);
foreach(['services.php','module-catalog.php','security.php'] as $file) file_put_contents($root.'/system/core/'.$file,'<?php');
file_put_contents($root.'/system/public-search.php','<?php');
file_put_contents($root.'/system/core/service-blocks.json','{"format":2,"blocks":{},"selected":[]}');
require $root.'/system/core/service-block-api.php';require $root.'/system/core/calculation-format.php';
function cms_module_id_valid($id): bool {return is_string($id)&&preg_match('/^[a-z][a-z0-9._-]*$/D',$id)===1;}
function cms_core_api_definitions(): array {
    // The test checks rejected dispatch before any private or module I/O.
    $spec=['version'=>1,'effect'=>'read','access'=>'public','fields'=>[],'required'=>[],'result'=>['ok'=>'boolean'],'handler'=>static fn()=>['ok'=>true]];
    return ['module.peer.view'=>$spec,'module.consumer.view'=>$spec,'search.fixture'=>$spec];
}
require_once $root.'/system/core/module-api.php';require_once $root.'/system/core/api.php';
$code=<<<'CODE'
<?php return [
    'scalar'=>static fn()=>cms_core_api_call('module.peer.view',[]),
    'batch'=>static fn()=>cms_core_api_read_many('module.peer.view',[[]]),
    'plan'=>static fn()=>cms_core_api_read_plan(['module.peer.view'=>[[]]]),
    'graph'=>static fn()=>cms_core_api_read_jobs([['read'=>['operation'=>'module.peer.view','input'=>[]]]]),
    'load'=>static fn()=>cms_module_api_provider('peer'),
    'internal'=>static fn()=>cms_module_api_batch([],[],null,null),
    'dispatch'=>static fn()=>cms_core_api_dispatch([],[],CmsCoreApiContext::anonymous(),null,null),
    'evidence'=>static fn()=>cms_core_api_call('evidence.read',[]),
    'core'=>static fn()=>cms_core_api_call('search.fixture',[]),
    'own'=>static fn()=>cms_core_api_call('module.consumer.view',[])
];
CODE;
$n=0;
foreach(['modules/consumer/run.php','templates/base-minimal/modules/consumer/view.php'] as $file){
    file_put_contents($root.'/'.$file,$code);$tests=require $root.'/'.$file;
    foreach($tests as $name=>$test){
        if(in_array($name,['own','core'],true)) {
            if ($test()!==['ok'=>true]) throw new LogicException('Allowed operation rejected: '.$name);
        } else {
            try {$test();throw new LogicException('Unexpected dispatch: '.$name);}
            catch(DomainException $e){if(!str_contains($e->getMessage(),'forbidden')) throw $e;}
        }
        ++$n;
    }
}
if(cms_core_api_call('module.peer.view',[])!==['ok'=>true]) throw new LogicException('Core dispatch unavailable.');++$n;
echo "PASS: $n runtime API boundary checks with fixture operation catalog.\n";
