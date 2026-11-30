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
        if ($act==='remove') {
            if (($_POST['confirm']??null)!=='1') throw new InvalidArgumentException(cms_t('module_remove_confirm'));
            if (!Module::removePackage($target)) throw new DomainException(cms_t('module_remove_host').' modules/'.$target.'/');
            $href=sps_admin_module_group_url(sps_admin_module_group_for($target,$registry));
        } elseif ($act==='schema') {
            Module::prepareSchema($target);
            System::notification('Подготовлена схема '.$target);
            $href='modules.php?act=info&module='.rawurlencode($target);
        } else {
            Module::setEnabled($target,$next==='1',$next==='0');
            System::notification(($next==='1'?'Включён ':'Отключён ').$target);
            $href=sps_admin_module_group_url(sps_admin_module_list_group($_GET['group']??null,sps_admin_module_groups($registry)));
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
$counts=sps_module_health_summary($report['modules']);
require DR.'/templates/admin/start.php';
?>
<section class="content">
<?php if($notice!==''): ?><p role="alert"><?=cms_h($notice)?></p><?php endif; ?>
<?php if($act==='info'):
    $def=$registry[$id];$row=$report['modules'][$id];
    $schemaModel=$row['schema'];
    $schemaModel['can_prepare']=$row['installed']&&!$row['missing']&&!$row['extensions']&&in_array($schemaModel['status'],['not-created','ready'],true);
    $schemaModel['module_id']=$id;$schemaModel['csrf']=$_SESSION['csrf']??'';
    $capabilityModel=$row['capabilities'];
    $facts=['Идентификатор'=>$id,'Назначение'=>$def['description']??'','Тип'=>$row['optional']?'Отключаемый':'Основной',
        'Состояние'=>$labels[$row['state']],'Запрошено'=>$row['requested']===null?'Неизвестно':($row['requested']?'Включение':'Отключение')];
?>
<dl class="module-info"><?php foreach($facts as $label=>$value): ?><dt><?=cms_h($label)?></dt><dd><?=cms_h($value)?></dd><?php endforeach; ?></dl>
<?php require DR.'/templates/admin/components/module-schema.php';require DR.'/templates/admin/components/module-capabilities.php'; ?>
<h2>Диагностика</h2>
<p><?=$row['installed']?'Пакет установлен.':'Пакет отсутствует.'?> <?=$row['missing']?'Комплект неполный.':'Проверенные файлы присутствуют.'?></p>
<?php if($row['missing']): ?><details open><summary>Отсутствующие файлы: <?=count($row['missing'])?></summary><ul><?php foreach($row['missing'] as $path): ?><li><code><?=cms_h($path)?></code></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if($row['extensions']): ?><p role="alert">Расширения PHP: <?=cms_h(implode(', ',$row['extensions']))?></p><?php endif; ?>
<p class="comment">Это локальная диагностика. Она не проверяет внешние API и токены.</p>
<?php if($theme=$def['theme']??null): ?><p>Шаблон: <code><?=cms_h($theme['directory'])?></code></p><p>Макеты: обычная страница<?=empty($theme['layouts'])?'':', '.cms_h(implode(', ',$theme['layouts']))?>.</p><?php endif; ?>
<?php if(!empty($def['relations'])): ?><h2>Связи</h2><table class="tables"><thead><tr><th>Компонент</th><th>Назначение</th><th>Состояние</th></tr></thead><tbody>
<?php foreach($def['relations'] as $peer=>$purpose): if(!isset($report['modules'][$peer])) continue;$related=$report['modules'][$peer];$href=!empty($registry[$peer]['core'])?'core.php?view=services':'modules.php?act=info&module='.rawurlencode($peer); ?>
<tr><td><a href="<?=cms_h($href)?>"><?=cms_h($related['title'])?></a></td><td><?=cms_h($purpose)?></td><td><?=cms_h($labels[$related['state']])?></td></tr>
<?php endforeach; ?></tbody></table><p>Связи сами по себе не изменяют состояние модулей.</p><?php endif; ?>
<?php if(!$row['optional']): ?><p>Основной компонент не отключается целиком.</p><?php elseif($row['state']==='off'): ?><p>Включение доступно в перечне модулей.</p><?php endif; ?>
<?php elseif($group==='connections'): ?>
<?php require_once DR.'/system/admin-module-connections.php'; ?>
<table class="tables module-connections"><thead><tr><th><?=cms_h(cms_t('module_connections'))?></th><th><?=cms_h(cms_t('status'))?></th></tr></thead><tbody>
<?php foreach(sps_module_connections($report) as $item): ?><tr><td><a href="<?=cms_h($item['url'])?>"><?=cms_h($item['title'])?></a></td><td><?=cms_h($item['state'])?></td></tr><?php endforeach; ?></tbody></table>
<?php else: ?>
<form method="get" action="modules.php" class="module-list-filter"><input type="hidden" name="group" value="<?=cms_h($group)?>">
<label><?=cms_h(cms_t('search'))?><input type="search" name="q" value="<?=cms_h($query)?>"></label>
<label><?=cms_h(cms_t('status'))?><select name="state"><?php foreach(['all'=>'all','ready'=>'enabled','off'=>'settings_disabled','problem'=>'settings_check_needed'] as $key=>$label): ?><option value="<?=$key?>" <?=$key===$filter?'selected':''?>><?=cms_h(cms_t($label))?></option><?php endforeach; ?></select></label><button type="submit"<?=cms_admin_icon_control('search',cms_t('find'))?>><?=cms_admin_icon('search')?></button></form>
<?php if($report['registry_errors']): ?><details><summary><?=cms_h(cms_t('diagnostics'))?>: <?=count($report['registry_errors'])?></summary><ul><?php foreach($report['registry_errors'] as $problem): ?><li><?=cms_h($problem)?></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php $shown=false;foreach($groups as $key=>$label): if($group!=='overview'&&$key!==$group)continue;
    $items=sps_admin_module_list_rows($report['modules'],$label,$filter,$query);
    if($filter!=='problem') $items=array_filter($items,static fn($row)=>$row['installed']);
    if(!$items)continue;$shown=true; ?>
<section class="module-group"><h2><?=cms_h(sps_admin_module_group_label($key,$label))?></h2><ul class="module-rows">
<?php foreach($items as $id=>$row): require DR.'/templates/admin/components/module-row.php'; endforeach; ?>
</ul></section><?php endforeach; if(!$shown): ?><p><?=cms_h(cms_t('empty'))?></p><?php endif; endif; ?>
</section>
<?php require DR.'/templates/admin/end.php';
