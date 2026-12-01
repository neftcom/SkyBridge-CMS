<?php
if(PHP_SAPI!=='cli')exit;
define('DR',dirname(__DIR__));
require DR.'/templates/admin/components/icons.php';
require DR.'/system/admin-module-list.php';
function sps_admin_csrf_input(): string {return '<input type="hidden" name="csrf" value="fixture">';}
function sps_admin_module_settings_url($id): ?string {return $id==='telegram'?'module.php?module=telegram&act=cfg':null;}
$registry=[];foreach(['ai-chat'=>'standalone','telegram'=>'output','max'=>'output','news-digest'=>'input','contact-inbox'=>'input','indexnow'=>'output'] as $id=>$purpose)$registry[$id]=['purpose'=>$purpose];
$rows=[];foreach($registry as $id=>$def)$rows[$id]=['id'=>$id,'title'=>$id,'purpose'=>$def['purpose'],'internal'=>false,'state'=>$id==='indexnow'?'off':'ready','requested'=>$id!=='indexnow','optional'=>in_array($id,['ai-chat','indexnow'],true),'installed'=>true,'missing'=>[],'extensions'=>[]];
$groups=sps_admin_module_groups();$filter='all';$query='';$labels=['ready'=>'Enabled','off'=>'Disabled'];
$fragments=[];$html='';foreach(array_keys($groups) as $group){
$modulePage=sps_admin_module_list_page($rows,$group,$filter,$query,1);
ob_start();require DR.'/templates/admin/components/module-list.php';$fragments[$group]=ob_get_clean();$html.=$fragments[$group];
}
function ck($ok,$msg): void {if(!$ok)throw new LogicException($msg);}
ck(substr_count($html,'class="module-group"')===3,'three occupied tabs display their own lists');
ck(substr_count($html,'data-icon="power"')===6&&substr_count($html,'data-icon="setting"')===6&&substr_count($html,'data-icon="trash"')===6,'three actions per module');
ck(substr_count($html,'name="csrf" value="fixture"')===2&&substr_count($html,'name="act" value="switch"')===2,'only eligible switch submits with CSRF');
ck(str_contains($html,'module.php?module=telegram&amp;act=cfg'),'direct module settings');
ck(str_contains($html,'modules.php?act=info&amp;module=indexnow&amp;remove=1&amp;return_group=output'),'explicit removal route retains list context');
ck(str_contains($html,'name="return_p" value="1"'),'page retained during switch');
if(($argv[1]??'')==='render')echo json_encode($fragments,JSON_THROW_ON_ERROR);else echo "PASS: grouped module list and native action rendering.\n";
