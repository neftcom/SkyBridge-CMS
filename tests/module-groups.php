<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/admin-module-list.php';
require_once dirname(__DIR__).'/system/admin-module-connections.php';
require_once dirname(__DIR__).'/system/admin-update-routes.php';
$n=0;function group_check($ok,$label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$registry=require dirname(__DIR__).'/system/module-registry.php';
$groups=sps_admin_module_groups();
group_check(array_keys($groups)===cms_module_group_ids(),'functional groups');
$context=sps_admin_module_list_context();
group_check(array_keys($context['tabs'])===array_keys($groups)&&$context['active']===cms_module_default_group(),'direct list default from group catalogue');
group_check(sps_admin_update_routes()['modules'][1]==='modules.php?group=diagnostics','package diagnostics owned by update centre');
group_check(sps_admin_update_context_kind('modules','index',['group'=>'diagnostics'])==='modules','diagnostics uses update context');
group_check(sps_admin_update_context_kind('modules','index',['group'=>'indexing'])===null,'functional module list is not an update route');
group_check(!isset($context['tabs']['diagnostics']),'package diagnostics not duplicated as functional group');
group_check(sps_admin_module_list_context('indexing')['active']==='indexing','services active');
group_check(sps_admin_module_list_context(['bad'])['active']==='indexing','invalid group');
group_check(sps_admin_module_group_for('sitemap',$registry)==='indexing','switch returns to functional category');
group_check(sps_admin_module_group_url('indexing')==='modules.php?group=indexing','canonical group URL');
$extended=$registry;$extended['fixture']=['purpose'=>'library','group'=>'development'];
group_check(sps_admin_module_group_for('fixture',$extended)==='development','external package selects its functional category');
$rows=[];
foreach($registry as $id=>$def)$rows[$id]=['id'=>$id,'title'=>$def['title'],'purpose'=>$def['purpose']??null,'group'=>$def['group']??null,'internal'=>!empty($def['internal']),'state'=>$id==='sitemap'?'off':($id==='telegram'?'degraded':'ready')];
foreach($groups as $key=>$label) {
    $selected=sps_admin_module_list_rows($rows,$key);
    group_check(count(array_filter($selected,fn($r)=>$r['group']!==$key||$r['internal']))===0,'group isolation '.$key);
}
group_check(array_keys(sps_admin_module_list_rows($rows,'indexing','off'))===['sitemap'],'state filter');
group_check(array_keys(sps_admin_module_list_rows($rows,'services','problem'))===['telegram'],'diagnostic filter');
group_check(array_keys(sps_admin_module_list_rows($rows,'materials','all','news-digest'))===['news-digest'],'query scoped');
$seen=[];foreach($groups as $key=>$label)foreach(sps_admin_module_list_rows($rows,$key) as $row){group_check(!isset($seen[$row['id']]),'module appears once '.$row['id']);$seen[$row['id']]=true;}
group_check(count($seen)===count(array_filter($rows,fn($r)=>!$r['internal'])),'all public modules classified');
foreach($registry as $id=>$def) if(empty($def['internal'])) {group_check(cms_module_package($id)['group']===$def['group'],'module manifest owns classification '.$id);}
foreach([null,[],['materials','services'],'unknown','diagnostics'] as $bad) {try {cms_module_group_key($bad);} catch(InvalidArgumentException $e) {group_check(true,'invalid category rejected');continue;} throw new LogicException('Invalid category accepted');}
$page=sps_admin_module_list_page($rows,'indexing','all','',1);
group_check($page['total']===1&&count($page['items'])===1,'one indexing module in their tab');
$fixture=sys_get_temp_dir().'/cms-removal-'.bin2hex(random_bytes(8));mkdir($fixture);mkdir($fixture.'/fixture');
try {
    $r=['fixture'=>['optional'=>true,'extension_package'=>true,'requires'=>[]]];$off=['installed'=>true,'requested'=>false];
    group_check(cms_module_removal_state('fixture',$r,$off,$fixture)==='ready','independent disabled package removable');
    group_check(cms_module_removal_state('fixture',$r,['installed'=>true,'requested'=>true],$fixture)==='module_remove_off','active removal rejected');
    $r['dependent']=['requires'=>['fixture']];
    group_check(cms_module_removal_state('fixture',$r,$off,$fixture)==='module_remove_blocked','dependency prevents removal');
    $r['dependent']['optional']=true;
    group_check(cms_module_removal_state('fixture',$r,$off,$fixture,['dependent'=>false])==='ready','disabled dependent does not prevent explicit removal');
    mkdir($fixture.'/dependent');$r['dependent']['health_files']=['modules/fixture/client.php'];
    try {group_check(cms_module_removal_state('fixture',$r,$off,$fixture,['dependent'=>false])==='module_remove_blocked','shared package file must remain available');} finally {rmdir($fixture.'/dependent');}
    group_check(cms_module_removal_state('sitemap',$registry,$off,$fixture)==='module_remove_unavailable','absent package cannot be removed');
} finally {rmdir($fixture.'/fixture');rmdir($fixture);}
foreach(['news-digest','contact-inbox','telegram','max','ai-chat','feeds','sitemap','text-library','payments','astro-calculations','astro-calendar','astro-horary','astro-interpretation','astro-jyotish','astro-natal','astro-prashna','veda'] as $id) {
    group_check(!empty($registry[$id]['optional']),'switchable extension '.$id);
    group_check(!cms_module_requested_state($registry[$id],[$id=>false],$id),'explicit disable '.$id);
    group_check(cms_module_requested_state($registry[$id],[$id=>true],$id),'explicit enable '.$id);
}
group_check(cms_module_requested_state($registry['telegram'],[],'telegram')&&!cms_module_requested_state($registry['ai-chat'],[],'ai-chat'),'initial states preserved');
$missing=$rows;$missing['telegram']['installed']=false;$missing['telegram']['state']='missing';
group_check(!isset(sps_admin_module_list_page($missing,'services','all','',1)['items']['telegram']),'removed packages hidden from ordinary list');
group_check(isset(sps_admin_module_list_page($missing,'services','problem','',1)['items']['telegram']),'missing packages visible to diagnostics');
$return=sps_admin_module_return_url(['return_group'=>'indexing','return_state'=>'off','return_q'=>'a & b','return_p'=>'2'],$groups);
parse_str(parse_url($return,PHP_URL_QUERY),$params);group_check($params===['group'=>'indexing','state'=>'off','q'=>'a & b','p'=>'2'],'return preserves filters and page');
$return=sps_admin_module_return_url(['return_group'=>'https://invalid.test','return_state'=>[],'return_q'=>[],'return_p'=>'-7'],$groups);
parse_str(parse_url($return,PHP_URL_QUERY),$params);group_check($params===['group'=>'indexing','state'=>'all','q'=>'','p'=>'1'],'return rejects invalid context');
$registered=array_keys($registry);sort($registered,SORT_STRING);
group_check($registered===['ai-chat','astro-calculations','astro-calendar','astro-horary','astro-interpretation','astro-jyotish','astro-natal','astro-prashna','avatars','contact-inbox','content-blocks','diagnostics','feeds','file_manager','max','news-digest','payments','site-diagnostics','site-editor','sitemap','telegram','text-library','veda'],'clean distribution registry contains only declared components');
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
