<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/admin-module-list.php';
require_once dirname(__DIR__).'/system/admin-module-connections.php';
$n=0;function group_check($ok,$label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
$registry=require dirname(__DIR__).'/system/module-registry.php';
$groups=sps_admin_module_groups($registry);
group_check(array_keys($groups)===['services','materials','structure'],'existing groups');
$context=sps_admin_module_list_context($registry);
group_check(array_keys($context['tabs'])===['overview','services','materials','structure','connections'] && $context['active']==='overview','overview first');
group_check(sps_admin_module_list_context($registry,'services')['active']==='services','services active');
group_check(sps_admin_module_list_context($registry,['bad'])['active']==='overview','invalid group');
group_check(sps_admin_module_group_for('indexnow',$registry)==='structure','switch returns to group');
group_check(sps_admin_module_group_url('services')==='modules.php?group=services','canonical group URL');
$extended=$registry;$extended['fixture']=['group'=>'Новая группа'];
group_check(count(sps_admin_module_groups($extended))===4,'new groups automatic');
$rows=[];
foreach($registry as $id=>$def) $rows[$id]=['id'=>$id,'title'=>$def['title'],'group'=>$def['group'],'internal'=>!empty($def['internal']),'state'=>$id==='indexnow'?'off':($id==='telegram'?'degraded':'ready')];
foreach($groups as $key=>$label) {
    $selected=sps_admin_module_list_rows($rows,$label);
    group_check($selected!==[] && count(array_filter($selected,fn($r)=>$r['group']!==$label || $r['internal']))===0,'group isolation '.$key);
}
group_check(array_keys(sps_admin_module_list_rows($rows,$groups['structure'],'off'))===['indexnow'],'state filter');
group_check(array_keys(sps_admin_module_list_rows($rows,$groups['services'],'problem'))===['telegram'],'diagnostic filter');
group_check(array_keys(sps_admin_module_list_rows($rows,$groups['materials'],'all','news-digest'))===['news-digest'],'query scoped');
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
foreach(['ru','en','de','fr','it','be'] as $lang) {
    $_GET=['lang'=>$lang];
    $context=sps_admin_module_list_context($registry);
    group_check($context['title']===cms_t('modules',$lang)&&$context['tabs']['connections'][0]===cms_t('module_connections',$lang),'localized list '.$lang);
}
$_GET=[];
foreach(['news-digest','contact-inbox','telegram','max','ai-chat','indexnow'] as $id) {
    group_check(!empty($registry[$id]['optional']),'switchable extension '.$id);
    group_check(cms_module_requested_state($registry[$id],[$id=>false],$id)===false,'explicit disable '.$id);
    group_check(cms_module_requested_state($registry[$id],[$id=>true],$id)===true,'explicit enable '.$id);
}
group_check(cms_module_requested_state($registry['telegram'],[],'telegram')&&!cms_module_requested_state($registry['ai-chat'],[],'ai-chat'),'initial states preserved');
require_once dirname(__DIR__).'/system/admin-session.php';
function sps_admin_module_settings_url(string $id): ?string {return 'module.php?module='.rawurlencode($id).'&act=cfg';}
$_SESSION['csrf']=str_repeat('a',64);$id='fixture';$group='overview';
$labels=['ready'=>'Enabled','off'=>'Disabled'];
$row=['requested'=>false,'installed'=>true,'state'=>'off','optional'=>true,'missing'=>[],'extensions'=>[],'title'=>'<Fixture>'];
ob_start();require dirname(__DIR__).'/templates/admin/components/module-row.php';$html=ob_get_clean();
group_check(str_contains($html,'data-icon="eye-off"')&&str_contains($html,'data-icon="setting"')&&str_contains($html,'data-icon="trash"'),'three row controls');
group_check(str_contains($html,'name="act" value="remove"')&&str_contains($html,'name="confirm" value="1" required')&&substr_count($html,'name="csrf"')===2,'confirmation and CSRF');
group_check(str_contains($html,'&lt;Fixture&gt;')&&!str_contains($html,'<Fixture>'),'module title escaped');
$row['requested']=true;$row['state']='ready';
ob_start();require dirname(__DIR__).'/templates/admin/components/module-row.php';$html=ob_get_clean();
group_check(!str_contains($html,'name="act" value="remove"')&&str_contains($html,'module.php?module=fixture&amp;act=cfg'),'enabled settings and removal guard');
echo "PASS: $n group, connection and module row checks.\n";
