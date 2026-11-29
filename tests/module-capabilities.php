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
$ai=$m;$ai['uses'][]='ai';$ai['capabilities']['ai']=['api'=>1,'tasks'=>['summarize'=>['data'=>'editorial','description'=>'Summarize selected material']]];
cap_check(cms_module_manifest_validate($ai,'notes')['capabilities']['ai']['tasks']['summarize']['data']==='editorial');
$bad=$ai;unset($bad['capabilities']['ai']);cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$ai;$bad['uses']=$m['uses'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$ai;$bad['capabilities']['ai']['tasks']['summarize']['granted']=true;cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$requests=cms_module_capability_registry('ai');
cap_check(isset($requests['site-editor']['tasks']['article-format'],$requests['site-editor']['tasks']['web-search'],$requests['site-editor']['tasks']['web-fetch'],$requests['news-digest']['tasks']['selection'],$requests['news-digest']['tasks']['draft'],$requests['telegram']['tasks']['assistant'],$requests['ai-chat']['tasks']['private-chat'],$requests['ai-chat']['tasks']['mixed-chat'],$requests['diagnostics']['tasks']['health-analysis']));
cap_check($requests['diagnostics']['tasks']['health-analysis']['data']==='diagnostic-summary');
$grouped=$m;$grouped['uses'][]='backups';$grouped['capabilities']['backup']=['api'=>1,'shared'=>[],
    'groups'=>['folder'=>['root'=>'folders','key'=>'folder_id','label'=>'title','tables'=>['folders','items']]]];
cap_check(isset(cms_module_manifest_validate($grouped,'notes')['capabilities']['backup']['groups']['folder']));
$bad=$grouped;$bad['capabilities']['backup']['groups']['folder']['tables']=['../core_accounts'];cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
$bad=$grouped;$bad['storage']='records';cap_reject(fn()=>cms_module_manifest_validate($bad,'notes'));
echo "PASS: core capability declarations, ownership and rejection cases.\n";
