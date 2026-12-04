<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/api.php';
$n=0;
function pga_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Project API assertion failed.');++$n;}
function pga_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){pga_check(true);return;}throw new LogicException('Unauthorized project operation accepted.');}
$catalog=cms_core_api_catalog();$ops=cms_project_api_definitions();
foreach($ops as $name=>$op) {
    pga_check($catalog[$name]['access']==='account'&&!isset($op['ai_public'])&&!isset($op['ai_account']));
    pga_check(cms_core_api_requirements(['access'],[$name=>1])===[$name=>1]);
    pga_check(!isset($catalog[$name]['handler']));
    if ($op['effect']==='write') pga_check($op['transport']==='browser_post');
    pga_reject(fn()=>cms_core_api_input($name,['actor'=>1]));
}
$create=['title'=>'Проект','visibility'=>'private'];
pga_check(cms_core_api_input('project.group.create',$create)===$create);
pga_reject(fn()=>cms_core_api_call('project.group.create',$create));
pga_reject(fn()=>cms_core_api_call('project.groups.mine',[]));
pga_reject(fn()=>cms_core_api_call('project.group.admin',['group_id'=>str_repeat('a',32)]));
$role=['group_id'=>str_repeat('a',32),'revision'=>1,'role_id'=>'','title'=>'Пользовательская роль','permissions'=>['project.files.read']];
pga_check(cms_core_api_input('project.role.save',$role)===$role);
foreach([['permissions'=>['x'=>1]],['revision'=>0],['role_id'=>1],['permissions'=>[1]]] as $bad)
    pga_reject(fn()=>cms_core_api_input('project.role.save',array_replace($role,$bad)));
pga_reject(fn()=>cms_core_api_call('project.role.save',$role,CmsCoreApiContext::anonymous()));
echo "PASS: $n typed project API contract and anonymous-denial checks.\n";
