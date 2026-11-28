<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/module-catalog.php';
function cap_check(bool $ok): void {if (!$ok) throw new LogicException('Capability check failed.');}
function cap_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}throw new LogicException('Invalid capability accepted.');}
$m=['id'=>'notes','api'=>1,'schema_version'=>1,'storage'=>'sql','requires'=>[],'title'=>'Notes','description'=>'Notes catalog','group'=>'materials','block'=>true,'uses'=>['search','wysiwyg','files'],'capabilities'=>['search'=>['api'=>1,'source'=>'block','deduplicate'=>'scope','types'=>['notes'=>['fields'=>['title','text'],'label'=>'title']]],'sitemap'=>['api'=>1,'types'=>['notes']]]];
cap_check(cms_module_manifest_validate($m,'notes')['uses']===$m['uses']);
cap_check(cms_module_manifest_validate($m,'notes')['capabilities']['search']['files']===false);
foreach(['core'=>true,'grants'=>['admin'],'storage'=>'core','uses'=>['missing']] as $k=>$v) cap_reject(fn()=>cms_module_manifest_validate(array_replace($m,[$k=>$v]),'notes'));
foreach(['source'=>'raw-sql','api'=>2,'types'=>['other'=>['fields'=>['title'],'label'=>'title']],'deduplicate'=>'global','files'=>'yes'] as $k=>$v) {
    $bad=$m;$bad['capabilities']['search'][$k]=$v;cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
}
$bad=$m;$bad['capabilities']['search']['types']['notes']['fields']=['title','secret'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$m;$bad['capabilities']['sitemap']['types']=['private'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
cap_check(cms_core_package('site-editor')&&cms_core_package('file_manager')&&!cms_core_package('notes'));
cap_check(array_keys(cms_module_capability_registry('search'))===['content-blocks']);
cap_check(!isset(cms_module_capability_registry('search')['ai-chat']));
cap_check(!isset(cms_module_discovery()['packages']['gallery'])&&!isset(cms_module_discovery()['packages']['forum'])&&isset(cms_tool_registry('search')['@content']));
foreach (['experts','documents','advantages','gratitude','newstape','jobs','scientific','events','publication'] as $retired) cap_check(!isset(cms_module_discovery()['packages'][$retired]));
cap_check(isset(cms_tool_capabilities('@content')['search']['types']['core-comment'])&&!in_array('core-comment',cms_tool_capabilities('@content')['sitemap']['types'],true));
foreach(cms_core_packages() as $id) {
    cap_check(cms_module_package($id)['storage']==='core');
    cap_check(cms_package_relative($id)==='system/core/'.$id);
    cap_check(!is_dir(cms_module_code_root().'/'.$id));
}
$media=$m;$media['capabilities']['media']=['api'=>1,'source'=>'scope'];
cap_check(cms_module_manifest_validate($media,'notes')['capabilities']['media']['source']==='scope');
$bad=$media;$bad['uses']=['search'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$media;$bad['storage']='none';cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$media;$bad['capabilities']['media']['records']=[];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$catalog=$media;$catalog['storage']='records';$catalog['capabilities']['media']=['api'=>1,'source'=>'catalog','records'=>['txt-{id}.dat']];
cap_check(cms_module_manifest_validate($catalog,'notes')['capabilities']['media']['source']==='catalog');
foreach(['../{id}.dat','{id}.php','txt-*.dat','txt-{id}/{id}.dat'] as $pattern) {
    $bad=$catalog;$bad['capabilities']['media']['records']=[$pattern];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
}
cap_check(cms_module_capability_registry('media')===[]);
$multi=$catalog;$multi['schema_version']=3;$multi['capabilities']['catalogs']=['api'=>1];
cap_check(cms_module_manifest_validate($multi,'notes')['capabilities']['catalogs']['api']===1);
foreach(['schema_version'=>1,'storage'=>'sql'] as $k=>$v) cap_reject(fn()=>cms_module_manifest_validate(array_replace($multi,[$k=>$v]),'notes'));
$bad=$multi;$bad['capabilities']['media']['source']='scope';unset($bad['capabilities']['media']['records']);cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$multi;$bad['capabilities']['search']['deduplicate']='placement';cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
cap_check(cms_module_capability_registry('catalogs')===[]);
foreach(cms_module_capability_registry('catalogs') as $id=>$def) cap_check(cms_module_package($id)['schema_version']===3);
echo "PASS: core capability declarations, ownership and rejection cases.\n";
