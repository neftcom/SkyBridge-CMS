<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/admin-module-list.php';
require_once dirname(__DIR__).'/system/admin-module-connections.php';
$n=0;function group_check($ok,$label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$registry=require dirname(__DIR__).'/system/module-registry.php';
$groups=sps_admin_module_groups($registry);
group_check(array_keys($groups)===['ai','publications','contacts','search','services'],'purpose groups');
$context=sps_admin_module_list_context($registry);
group_check(array_keys($context['tabs'])===['all',...array_keys($groups),'diagnostics']&&$context['active']==='all','direct list default');
group_check(sps_admin_module_list_context($registry,'services')['active']==='services','services active');
group_check(sps_admin_module_list_context($registry,['bad'])['active']==='all','invalid group');
group_check(sps_admin_module_group_for('indexnow',$registry)==='search','switch returns to purpose');
group_check(sps_admin_module_group_url('services')==='modules.php?group=services','canonical group URL');
$extended=$registry;$extended['fixture']=['group'=>'Новая группа'];
group_check(count(sps_admin_module_groups($extended))===6,'new groups automatic');
$rows=[];
foreach($registry as $id=>$def)$rows[$id]=['id'=>$id,'title'=>$def['title'],'group'=>$def['group'],'internal'=>!empty($def['internal']),'state'=>$id==='indexnow'?'off':($id==='telegram'?'degraded':'ready')];
foreach($groups as $key=>$label) {
    $selected=sps_admin_module_list_rows($rows,$key);
    group_check($selected!==[]&&count(array_filter($selected,fn($r)=>sps_admin_module_group_key($r['id'],$r['group'])!==$key||$r['internal']))===0,'group isolation '.$key);
}
group_check(array_keys(sps_admin_module_list_rows($rows,'all','off'))===['indexnow'],'state filter');
group_check(array_keys(sps_admin_module_list_rows($rows,'services','problem'))===['telegram'],'diagnostic filter');
group_check(array_keys(sps_admin_module_list_rows($rows,'all','all','news-digest'))===['news-digest'],'query scoped');
$page=sps_admin_module_list_page($rows,$groups,'all','all','',1);
group_check($page['total']===6&&count($page['items'])===6,'all six installed modules immediately visible');
$fixture=sys_get_temp_dir().'/cms-removal-'.bin2hex(random_bytes(8));mkdir($fixture);mkdir($fixture.'/fixture');
try {
    $r=['fixture'=>['optional'=>true,'extension_package'=>true,'requires'=>[]]];$off=['installed'=>true,'requested'=>false];
    group_check(cms_module_removal_state('fixture',$r,$off,$fixture)==='ready','independent disabled package removable');
    group_check(cms_module_removal_state('fixture',$r,['installed'=>true,'requested'=>true],$fixture)==='module_remove_disabled','active removal rejected');
    $r['dependent']=['requires'=>['fixture']];
    group_check(cms_module_removal_state('fixture',$r,$off,$fixture)==='module_remove_blocked','dependency prevents removal');
    group_check(cms_module_removal_state('indexnow',$registry,$off,$fixture)==='module_remove_blocked','bundled package protected');
} finally {rmdir($fixture.'/fixture');rmdir($fixture);}
$registered=array_keys($registry);sort($registered,SORT_STRING);
group_check($registered===['ai-chat','base-minimal','contact-inbox','content-blocks','diagnostics','file_manager','indexnow','max','mod.sitemap','news-digest','site-editor','telegram'],'clean distribution registry contains only declared components');
$report=['modules'=>['fixture'=>['installed'=>true,'requested'=>true,'missing'=>[]]]];
group_check(sps_module_connection_state($report,'fixture',fn()=>'test')==='test','local read');
$report['modules']['fixture']['requested']=false;
group_check(sps_module_connection_state($report,'fixture',fn()=>throw new LogicException('not called'))==='Модуль выключен','disabled skips read');
group_check(sps_module_connection_state($report,'absent',fn()=>throw new LogicException('not called'))==='Модуль недоступен','missing skips read');
$report['modules']['fixture']['requested']=true;
$previousLog=ini_get('error_log');$expectedLog=tempnam(sys_get_temp_dir(),'cms-group-log-');
if ($expectedLog===false) throw new RuntimeException('Cannot create expected diagnostic log.');
try {
    ini_set('error_log',$expectedLog);
    group_check(sps_module_connection_state($report,'fixture',fn()=>throw new RuntimeException('secret-fixture'))==='Не удалось прочитать настройки','errors not exposed');
    $log=file_get_contents($expectedLog);
    group_check(is_string($log)&&str_contains($log,'RuntimeException')&&!str_contains($log,'secret-fixture'),'expected diagnostic stays private');
} finally {ini_set('error_log',(string)$previousLog);unlink($expectedLog);}
group_check(sps_module_connection_ai(['active'=>'none'],[])==='Основная модель не выбрана','no active model');
group_check(sps_module_connection_ai(['active'=>'legacy'],['configured'=>true,'enabled'=>true,'verified'=>false])==='Настроено, требуется проверка','configured not verified');
group_check(sps_module_connection_messenger(true,['channel'=>'-100123','auto'=>true])==='Канал настроен · автопубликация включена','channel without private ID');
group_check(sps_module_connection_webhook(['token'=>'secret','accept'=>true])==='Прием разрешен локально','webhook local state');
echo "PASS: $n group and connection status checks.\n";
