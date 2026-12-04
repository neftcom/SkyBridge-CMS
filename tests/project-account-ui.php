<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
$_GET=['lang'=>'en'];$_COOKIE=[];$_SERVER['REQUEST_METHOD']='GET';
require_once $root.'/system/core/project-account.php';
require_once $root.'/system/core/project-groups.php';
require_once $root.'/templates/base-minimal/components/field-control.php';
$n=0;
function pau_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function pau_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){pau_check(true,'rejected');return;}throw new LogicException('Invalid form or profile accepted');}
$group=str_repeat('a',32);
$base=['act'=>'project_action','csrf'=>'fixture','complete'=>'1'];
$create=$base+['operation'=>'project.group.create','title'=>'My project','visibility'=>'private'];
pau_check(cms_project_account_form($create)['input']===['title'=>'My project','visibility'=>'private'],'typed create');
$role=$base+['operation'=>'project.role.save','group_id'=>$group,'revision'=>'7','role_id'=>'','title'=>'My role'];
pau_check(cms_project_account_form($role)['input']['permissions']===[],'complete empty grant selection');
pau_check(cms_project_account_form($role+['permissions'=>['project.files.read']])['input']['revision']===7,'typed revision and grants');
foreach([$create+['actor'=>1],$role+['permissions'=>['x'=>'project.files.read']],$role+['permissions'=>[1]],
    array_replace($role,['revision'=>['7']]),array_replace($role,['revision'=>'0']),
    array_replace($role,['revision'=>'999999999999999999999999999999']),
    array_replace($role,['group_id'=>'../group']),array_diff_key($role,['complete'=>true]),
    array_replace($role,['complete'=>'0']),array_replace($create,['operation'=>'scheduler.enqueue']),
    array_replace($create,['operation'=>'project.groups.mine'])] as $bad) pau_reject(fn()=>cms_project_account_form($bad));
$leave=$base+['operation'=>'project.member.leave','group_id'=>$group,'revision'=>'7'];
pau_reject(fn()=>cms_project_account_form($leave));
pau_check(cms_project_account_form($leave+['confirm'=>'1'])['input']===['group_id'=>$group,'revision'=>7],'self leave has no caller-supplied actor');
$reply=$base+['operation'=>'project.member.reply','group_id'=>$group,'revision'=>'7','accept'=>'0'];
pau_check(cms_project_account_form($reply)['input']['accept']===false,'explicit decline');
pau_reject(fn()=>cms_project_account_form(array_replace($reply,['accept'=>'true'])));
$invite=$base+['operation'=>'project.member.invite_login','group_id'=>$group,'revision'=>'7','login'=>'alex.dev'];
pau_check(cms_project_account_form($invite)['input']['roles']===[],'invite without roles');
pau_reject(fn()=>cms_project_account_form($invite+['account_id'=>'5']));
pau_reject(fn()=>cms_project_account_submit($create,CmsCoreApiContext::anonymous()));
$provider=['id'=>'profile-fixture','api'=>1,'schema_version'=>1,'storage'=>'none','uses'=>['modules','users'],
    'permissions'=>['profile'],'provides_operations'=>['summary'=>['version'=>1,'access'=>'account','effect'=>'read',
    'description'=>'Private summary','permission'=>'profile','fields'=>[],'required'=>[],'result'=>cms_profile_section_result_spec()]],
    'profile_sections'=>['summary'=>['title'=>'profile_title','operation'=>'summary','version'=>1]]];
pau_check(cms_module_manifest_validate($provider,$provider['id'])['profile_sections']===$provider['profile_sections'],'typed module profile extension');
$bad=$provider;$bad['profile_sections']['summary']['version']=2;pau_reject(fn()=>cms_module_manifest_validate($bad,$bad['id']));
$bad=$provider;$bad['profile_sections']['summary']['renderer']='evil.php';pau_reject(fn()=>cms_module_manifest_validate($bad,$bad['id']));
$bad=$provider;$bad['provides_operations']['summary']['fields']=['actor'=>'positive'];pau_reject(fn()=>cms_module_manifest_validate($bad,$bad['id']));
$bad=$provider;$bad['provides_operations']['summary']['access']='public';unset($bad['provides_operations']['summary']['permission']);pau_reject(fn()=>cms_module_manifest_validate($bad,$bad['id']));
$bad=$provider;$bad['provides_operations']['summary']['result']['html']='string';pau_reject(fn()=>cms_module_manifest_validate($bad,$bad['id']));
$bad=$provider;$bad['uses']=['modules'];pau_reject(fn()=>cms_module_manifest_validate($bad,$bad['id']));
foreach(['','/account.php?tab=projects','https://github.com/example'] as $href) pau_check(cms_profile_section_href($href),'allowed link');
foreach(['//example.com','/\\example.com','javascript:alert(1)','data:text/html,hi','http://example.com','https://user:pass@example.com',"https://example.com/\nnext"] as $href)
    pau_check(!cms_profile_section_href($href),'unsafe link blocked');
$items=[['label'=>'<script>unsafe</script>','value'=>'<b>raw</b>','href'=>'https://github.com/example']];
pau_check(cms_profile_section_items($items)===$items,'plain text data retained for escaping');
pau_reject(fn()=>cms_profile_section_items([['label'=>'X','value'=>'Y','href'=>'javascript:alert(1)']]));
pau_reject(fn()=>cms_profile_section_items([['label'=>'X','value'=>'Y','href'=>'','html'=>'<b>']]));
$row=['group_id'=>$group,'title'=>'<Unsafe project>','visibility'=>'private','revision'=>7,'owner_account_id'=>1];
$roles=[['role_id'=>'r-admin','title'=>'Coordinator','permissions'=>['project.roles.manage','project.members.manage','project.members.invite','project.files.read'],'revision'=>1],
    ['role_id'=>'r-read','title'=>'Reader','permissions'=>['project.files.read'],'revision'=>1],
    ['role_id'=>'r-write','title'=>'Developer','permissions'=>['project.files.edit'],'revision'=>1]];
$members=[['account_id'=>1,'login'=>'owner','state'=>'active','revision'=>1,'roles'=>[],'eligible'=>1],
    ['account_id'=>2,'login'=>'coordinator','state'=>'active','revision'=>1,'roles'=>['r-admin'],'eligible'=>1],
    ['account_id'=>3,'login'=>'stronger','state'=>'active','revision'=>1,'roles'=>['r-read','r-write'],'eligible'=>1],
    ['account_id'=>4,'login'=>'reader','state'=>'active','revision'=>1,'roles'=>['r-read'],'eligible'=>1]];
$admin=cms_project_admin_controls($row,2,$roles[0]['permissions'],$roles,$members);
pau_check(!$admin['roles'][0]['editable']&&!$admin['roles'][1]['editable']&&!$admin['roles'][2]['assignable'],'self and stronger assigned roles protected');
pau_check(!$admin['members'][0]['manageable']&&!$admin['members'][1]['manageable']&&!$admin['members'][2]['manageable']&&$admin['members'][3]['manageable'],'exact delegation boundary');
$selected=['group_id'=>$group,'title'=>$row['title'],'state'=>'active','visibility'=>'private','revision'=>7,
    'membership'=>'active','is_owner'=>0,'roles'=>[['role_id'=>'r-admin','title'=>'Coordinator']],'owner_offer'=>null,'can_admin'=>true];
$admin['owner_offer']=null;
$vm=['csrf'=>'fixture','projects'=>['groups'=>[$selected],'can_create'=>true,'selected'=>$selected,'admin'=>$admin],
    'profile_sections'=>[['id'=>'module.fixture.summary','title'=>'<Unsafe section>','items'=>$items]]];
ob_start();require $root.'/templates/base-minimal/account/projects.php';$html=ob_get_clean();
pau_check(str_contains($html,'&lt;Unsafe project&gt;')&&!str_contains($html,'<Unsafe project>'),'project title escaped');
pau_check(str_contains($html,'value="project.member.invite_login"')&&str_contains($html,'name="login"'),'exact login invitation form');
pau_check(!str_contains($html,'value="project.group.archive"')&&!str_contains($html,'value="project.role.delete"'),'unavailable operations absent');
pau_check(substr_count($html,'<form ')===substr_count($html,'name="complete"'),'completion marker for every form');
ob_start();require $root.'/templates/base-minimal/account/profile-sections.php';$html=ob_get_clean();
pau_check(str_contains($html,'&lt;Unsafe section&gt;')&&str_contains($html,'&lt;script&gt;unsafe&lt;/script&gt;')&&str_contains($html,'&lt;b&gt;raw&lt;/b&gt;')&&!str_contains($html,'<script>'),'profile section escaped');
echo "PASS: $n project form, scoped administration and private profile section checks.\n";
