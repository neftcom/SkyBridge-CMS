<?php
require dirname(__DIR__).'/system/global.dat';
if ($status!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/module-health.php';
require_once DR.'/system/admin-navigation.php';
require_once DR.'/system/admin-module-list.php';
$registry=Module::registry();
$notice='';
$method=$_SERVER['REQUEST_METHOD']??'GET';
if ($method==='POST'&&in_array($act,['switch','schema','remove'],true)) {
    sps_admin_post();
    try {
        $target=$_POST['module']??null;
        $def=is_string($target)?($registry[$target]??null):null;
        if (!$def||!empty($def['core'])) throw new InvalidArgumentException('Выберите устанавливаемый компонент.');
        $row=sps_module_health_report()['modules'][$target];
        $next=$_POST['enable']??null;
        if ($act==='switch'&&!in_array($next,['0','1'],true)) throw new InvalidArgumentException('Выберите состояние.');
        if (($act==='schema'||$next==='1')&&(!$row['installed']||$row['missing']||$row['extensions']))
            throw new DomainException('Сначала исправьте комплект файлов и окружение PHP.');
        if($act==='remove') {
            if(($_POST['confirm']??null)!=='1')throw new DomainException(cms_t('module_remove_confirm'));
            Module::removePackage($target);
            System::notification(cms_t('module_removed').' '.$target);
            $href='modules.php';
        } elseif ($act==='schema') {
            Module::prepareSchema($target);
            System::notification('Подготовлена схема '.$target);
            $href='modules.php?act=info&module='.rawurlencode($target);
        } else {
            Module::setEnabled($target,$next==='1',$next==='0');
            System::notification(($next==='1'?'Включён ':'Отключён ').$target);
            $group=sps_admin_module_list_group($_POST['return_group']??sps_admin_module_group_for($target,$registry),sps_admin_module_groups($registry));
            if($group==='diagnostics')$group='all';
            $filter=$_POST['return_state']??'all';if(!in_array($filter,['all','ready','off','problem'],true))$filter='all';
            $query=is_string($_POST['return_q']??null)?$_POST['return_q']:'';
            $page=max(1,filter_var($_POST['return_p']??1,FILTER_VALIDATE_INT)?:1);
            $href='modules.php?'.http_build_query(['group'=>$group,'state'=>$filter,'q'=>$query,'p'=>$page]);
        }
        header('Location: '.$href,true,303);exit;
    } catch(Throwable $failure) {
        http_response_code(409);
        $notice=$failure instanceof InvalidArgumentException||$failure instanceof DomainException||
            ($failure instanceof RuntimeException&&!($failure instanceof PDOException))?$failure->getMessage():'Состояние не изменено.';
        $act='index';
    }
} elseif (!in_array($act,['index','info'],true)||!in_array($method,['GET','HEAD'],true)) {http_response_code(405);exit;}
$id=$_GET['module']??null;
if ($act==='info'&&(!is_string($id)||!isset($registry[$id])||!empty($registry[$id]['core']))) {http_response_code(404);exit;}
$report=sps_module_health_report();
$labels=sps_module_health_labels();
$groups=sps_admin_module_groups($registry);
$group=sps_admin_module_list_group($_GET['group']??null,$groups);
$filter=$_GET['state']??'all';
if (!in_array($filter,['all','ready','off','problem'],true)) $filter='all';
$query=is_string($_GET['q']??null)?trim($_GET['q']):'';
$page=max(1,filter_var($_GET['p']??1,FILTER_VALIDATE_INT)?:1);
$modulePage=sps_admin_module_list_page($report['modules'],$groups,$group,$filter,$query,$page);
require DR.'/templates/admin/start.php';
?>
<section class="content">
<?php if($notice!==''): ?><p role="alert"><?=cms_h($notice)?></p><?php endif; ?>
<?php if($act==='info'):
    $def=$registry[$id];$row=$report['modules'][$id];
    $schemaModel=$row['schema'];
    $schemaModel['can_prepare']=false; // First activation owns initialization; details are diagnostic.
    $schemaModel['module_id']=$id;$schemaModel['csrf']=$_SESSION['csrf']??'';
    $capabilityModel=$row['capabilities'];
    $facts=['ID'=>$id,cms_t('description')=>$def['description']??'',cms_t('status')=>$labels[$row['state']],cms_t('enabled')=>$row['requested']===null?'—':cms_t($row['requested']?'yes':'no')];
?>
<?php if(($_GET['remove']??null)==='1'): ?>
<h2><?=cms_h(cms_t('module_remove_package'))?></h2>
<p><?=cms_h(cms_t('module_remove_preserve'))?></p>
<?php $removal=cms_module_removal_state($id,$registry,$row); ?>
<?php if($removal==='ready'): ?><form method="post" action="modules.php"><?=sps_admin_csrf_input()?><input type="hidden" name="act" value="remove"><input type="hidden" name="module" value="<?=cms_h($id)?>"><label class="core-inline"><input type="checkbox" name="confirm" value="1" required><?=cms_h(cms_t('module_remove_confirm'))?></label><button type="submit"<?=cms_admin_icon_control('trash',cms_t('module_remove_package'))?>><?=cms_admin_icon('trash')?></button></form>
<?php else: ?><p role="status"><?=cms_h(cms_t($removal))?></p><?php if($removal==='module_remove_host'): ?><p><code><?=cms_h('modules/'.$id.'/')?></code></p><?php endif; endif; ?>
<p><a href="modules.php"><?=cms_h(cms_t('previous'))?></a></p>
<?php else: ?>
<dl class="module-info"><?php foreach($facts as $label=>$value): ?><dt><?=cms_h($label)?></dt><dd><?=cms_h($value)?></dd><?php endforeach; ?></dl>
<?php require DR.'/templates/admin/components/module-schema.php';require DR.'/templates/admin/components/module-capabilities.php'; ?>
<h2><?=cms_h(cms_t('settings_check'))?></h2>
<?php if(!$row['installed']): ?><p><?=cms_h(cms_t('module_missing'))?></p><?php endif; ?>
<?php if($row['missing']): ?><details open><summary><?=cms_h(cms_t('module_incomplete'))?>: <?=count($row['missing'])?></summary><ul><?php foreach($row['missing'] as $path): ?><li><code><?=cms_h($path)?></code></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if($row['extensions']): ?><p role="alert"><?=cms_h(cms_t('module_degraded'))?>: <?=cms_h(implode(', ',$row['extensions']))?></p><?php endif; ?>
<p class="comment">Это локальная диагностика. Она не проверяет внешние API и токены.</p>
<?php if($theme=$def['theme']??null): ?><p>Шаблон: <code><?=cms_h($theme['directory'])?></code></p><p>Макеты: обычная страница<?=empty($theme['layouts'])?'':', '.cms_h(implode(', ',$theme['layouts']))?>.</p><?php endif; ?>
<?php if(!empty($def['relations'])): ?><h2>Связи</h2><table class="tables"><thead><tr><th>Компонент</th><th>Назначение</th><th>Состояние</th></tr></thead><tbody>
<?php foreach($def['relations'] as $peer=>$purpose): if(!isset($report['modules'][$peer])) continue;$related=$report['modules'][$peer];$href=!empty($registry[$peer]['core'])?'core.php?view=services':'modules.php?act=info&module='.rawurlencode($peer); ?>
<tr><td><a href="<?=cms_h($href)?>"><?=cms_h($related['title'])?></a></td><td><?=cms_h($purpose)?></td><td><?=cms_h($labels[$related['state']])?></td></tr>
<?php endforeach; ?></tbody></table><p>Связи сами по себе не изменяют состояние модулей.</p><?php endif; ?>
<?php if(!$row['optional']): ?><p><?=cms_h(cms_t('module_required'))?></p><?php endif; ?>
<?php endif; elseif($group==='diagnostics'): ?>
<?php if($report['registry_errors']): ?><details open><summary><?=cms_h(cms_t('module_registry_errors'))?>: <?=count($report['registry_errors'])?></summary><ul><?php foreach($report['registry_errors'] as $problem): ?><li><?=cms_h($problem)?></li><?php endforeach; ?></ul></details><?php endif; ?>
<h2><?=cms_h(cms_t('module_connections'))?></h2>
<?php require_once DR.'/system/admin-module-connections.php'; ?>
<table class="tables module-connections"><thead><tr><th><?=cms_h(cms_t('module_connections'))?></th><th><?=cms_h(cms_t('status'))?></th></tr></thead><tbody>
<?php foreach(sps_module_connections($report) as $item): ?><tr><td><a href="<?=cms_h($item['url'])?>"><?=cms_h($item['title'])?></a></td><td><?=cms_h($item['state'])?></td></tr><?php endforeach; ?></tbody></table>
<?php else: require DR.'/templates/admin/components/module-list.php'; endif; ?>
</section>
<?php require DR.'/templates/admin/end.php';
