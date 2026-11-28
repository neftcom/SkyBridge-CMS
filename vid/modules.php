<?php
require '../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit('Требуется вход в панель управления.');}
$notice='';
require_once DR.'/system/module-health.php';
require_once DR.'/system/admin-navigation.php';
if ($_SERVER['REQUEST_METHOD']==='POST' && in_array($act,['switch','schema'],true)) {
    sps_admin_post();
    try {
        $id=$_POST['module'] ?? null;$next=$_POST['enable'] ?? null;
        if ($act==='switch'&&!in_array($next,['0','1'],true)) throw new RuntimeException('Выберите действие.');
        if (!is_string($id) || !isset(Module::registry()[$id]) || !empty(Module::registry()[$id]['core'])) throw new RuntimeException('Неизвестный или встроенный компонент.');
        $row=sps_module_health_report()['modules'][$id];
        if (($act==='schema'||$next==='1') && (!$row['installed'] || $row['missing'] || $row['extensions']))
            throw new RuntimeException('Сначала устраните недостатки комплекта модуля или среды PHP.');
        if ($act==='schema') {
            Module::prepareSchema($id);
            System::notification('Подготовлена схема модуля '.$id);
            header('Location: modules.php?act=info&module='.rawurlencode($id),true,303);exit;
        }
        Module::setEnabled($id,$next==='1',$next==='0');
        System::notification(($next==='1'?'Включен модуль ':'Отключен модуль ').$id);
        header('Location: '.sps_admin_module_group_url(sps_admin_module_group_for($id,Module::registry())),true,303);exit;
    } catch (Throwable $e) {
        http_response_code(409);
        $notice=!($e instanceof PDOException)&&($e instanceof RuntimeException||$e instanceof DomainException||$e instanceof InvalidArgumentException)?$e->getMessage():'Не удалось сохранить состояние модуля.';
    }
} elseif (!in_array($act,['index','info'],true) || !in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {
    http_response_code(405);exit('Действие недоступно.');
}
$id=$_GET['module'] ?? null;
if ($act==='info' && (!is_string($id) || !isset(Module::registry()[$id]) || !empty(Module::registry()[$id]['core']))) {http_response_code(404);exit('Модуль не найден.');}
$report=sps_module_health_report();$labels=sps_module_health_labels();
$schemaModel=null;
if ($act==='info'&&isset($report['modules'][$id])) {
    $entry=$report['modules'][$id];$schemaModel=$entry['schema'];
    $schemaModel['can_prepare']=$entry['installed']&&!$entry['missing']&&!$entry['extensions']&&in_array($schemaModel['status'],['not-created','update','ready'],true);
    $schemaModel['module_id']=$id;$schemaModel['csrf']=$_SESSION['csrf']??'';
    $capabilityModel=$entry['capabilities'];
}
$filter=$_GET['state'] ?? 'all';if (!in_array($filter,['all','ready','off','problem'],true)) $filter='all';
$query=$_GET['q'] ?? '';if (!is_string($query)) $query='';$query=trim($query);
$counts=sps_module_health_summary($report['modules']);
$groups=sps_admin_module_groups(Module::registry());
$group=sps_admin_module_list_group($_GET['group'] ?? null,$groups);
require DR.'/templates/admin/start.php';
?>
<?php if ($act==='info'): $def=Module::registry()[$id];$row=$report['modules'][$id]; ?>
<div class="content">
<dl class="module-info">
<?php foreach (['Идентификатор'=>$id,'Назначение'=>$def['description'],'Тип'=>$row['optional']?'Отключаемый':'Основной компонент сайта',
    'Состояние'=>$labels[$row['state']],'Запрошенное состояние'=>$row['requested']===null?'Неизвестно':($row['requested']?'Включен':'Выключен')] as $name=>$v): ?>
<dt><?=sps_panel_h($name)?></dt><dd><?=sps_panel_h($v)?></dd><?php endforeach;?></dl>
<?php require DR.'/templates/admin/components/module-schema.php'; ?>
<?php require DR.'/templates/admin/components/module-capabilities.php'; ?>
<h2>Локальная диагностика</h2>
<p><?=$row['installed']?'Каталог установлен.':'Каталог отсутствует.'?> <?=!$row['missing']?'Проверенные файлы на месте.':'Требуется восстановить комплект файлов.'?></p>
<?php if ($row['missing']): ?><details open><summary>Отсутствующие или недоступные файлы (<?=count($row['missing'])?>)</summary><ul><?php foreach ($row['missing'] as $path): ?><li><code><?=sps_panel_h($path)?></code></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if ($row['extensions']): ?><p role="alert">Недоступные расширения PHP: <?=sps_panel_h(implode(', ',$row['extensions']))?></p><?php endif; ?>
<p class="comment">Локальная диагностика не подтверждает доступ к API, корректность токенов или выполнение сетевой операции. Для этого используйте проверки в настройках соответствующего сервиса.</p>
<?php if ($theme=$def['theme'] ?? null): ?><p>Каталог оформления: <code><?=sps_panel_h($theme['directory'])?></code></p><p>Макеты: обычная страница, <?=sps_panel_h(implode(', ',$theme['layouts']))?>.</p><?php endif; ?>
<?php if ($def['relations']): ?><h2>Связанные модули</h2><table class="tables"><thead><tr><th>Модуль</th><th>Назначение связи</th><th>Состояние</th></tr></thead><tbody>
<?php foreach ($def['relations'] as $target=>$purpose): if (!isset($report['modules'][$target])) continue;$related=$report['modules'][$target]; ?>
<tr><td><?php if(!empty(Module::registry()[$target]['core'])): ?><a href="core.php?view=services"><?=sps_panel_h($related['title'])?></a><?php else: ?><a href="modules.php?act=info&amp;module=<?=rawurlencode($target)?>"><?=sps_panel_h($related['title'])?></a><?php endif; ?></td><td><?=sps_panel_h($purpose)?></td><td><?=sps_panel_h($labels[$related['state']])?></td></tr>
<?php endforeach; ?></tbody></table><p class="comment">Связи не включают и не выключают другие компоненты автоматически.</p><?php endif; ?>
<?php if (!$row['optional']): ?><p>Основной компонент нельзя отключить целиком: отдельные функции и вывод материалов настраиваются внутри модулей.</p><?php elseif ($row['state']==='off'): ?><p>Для включения используйте значок в перечне модулей.</p><?php endif; ?></div>
<?php else: ?><div class="content"><?php if ($notice): ?><p role="alert"><?=sps_panel_h($notice)?></p><?php endif;?>
<?php if ($group==='overview'): ?>
<p>Модулей: <?=$counts['total']?> · Локально готовы: <?=$counts['ready']?> · Выключены: <?=$counts['off']?> · Требуют проверки: <?=$counts['problem']?>.</p>
<?php if ($report['registry_errors']): ?><details open><summary>Ошибки реестра (<?=count($report['registry_errors'])?>)</summary><ul><?php foreach ($report['registry_errors'] as $error): ?><li><?=sps_panel_h($error)?></li><?php endforeach; ?></ul></details><?php endif; ?>
<h2>Подключения и сервисы</h2>
<p class="comment">Состояние по сохраненным настройкам. Новые сетевые запросы не выполняются; актуальную доступность API проверяйте внутри соответствующего модуля.</p>
<?php require_once DR.'/system/admin-module-connections.php'; ?>
<table class="tables module-connections"><thead><tr><th>Подключение</th><th>Состояние</th></tr></thead><tbody>
<?php foreach (sps_module_connections($report) as $connection): ?>
<tr><td><a href="<?=sps_panel_h($connection['url'])?>"><?=sps_panel_h($connection['title'])?></a></td><td><?=sps_panel_h($connection['state'])?></td></tr>
<?php endforeach; ?></tbody></table>
<h2>Группы модулей</h2>
<p><?php foreach ($groups as $key=>$label):
    $groupCounts=sps_module_health_summary(sps_admin_module_list_rows($report['modules'],$label)); ?>
<a href="<?=sps_panel_h(sps_admin_module_group_url($key))?>"><?=sps_panel_h($label)?> (<?=$groupCounts['total']?>)</a><?php if ($groupCounts['problem']): ?> — <a href="<?=sps_panel_h(sps_admin_module_group_url($key).'&state=problem')?>">проверить: <?=$groupCounts['problem']?></a><?php endif; ?>
<?php if ($key!==array_key_last($groups)): ?> · <?php endif; ?>
<?php endforeach; ?></p>
<?php else: ?>
<?php $items=sps_admin_module_list_rows($report['modules'],$groups[$group],$filter,$query); ?>
<form class="module-list-filter" method="get" action="modules.php"><input type="hidden" name="group" value="<?=sps_panel_h($group)?>"><label>Поиск <input type="search" name="q" value="<?=sps_panel_h($query)?>" placeholder="Название или идентификатор"></label><label>Состояние <select name="state">
<?php foreach (['all'=>'Все','ready'=>'Готовые','off'=>'Выключенные','problem'=>'Требуют проверки'] as $value=>$label): ?><option value="<?=$value?>" <?=$filter===$value?'selected':''?>><?=$label?></option><?php endforeach; ?></select></label><button>Показать</button></form>
<?php if (!$items): ?><p>Модулей по заданному условию нет.</p><?php else: ?>
<ul class="module-rows">
<?php foreach ($items as $key=>$row):
$active=$row['requested']===true;$ready=$row['installed'] && $active;$label=$labels[$row['state']];
$toggle=$row['optional'] && $row['installed'] && $row['requested']!==null && ($active || (!$row['missing'] && !$row['extensions']));
?>
<li><div><a href="modules.php?act=info&amp;module=<?=rawurlencode($key)?>"><?=sps_panel_h($row['title'])?></a><?php if (sps_module_health_problem($row)): ?> <small class="module-problem">— требуется проверка</small><?php endif; ?></div>
<div class="module-state"><?php
if ($toggle) echo sps_admin_button(sps_admin_module_group_url($group),['module'=>$key,'act'=>'switch','enable'=>$active?'0':'1'],$label.($active?' — выключить':' — включить'),false,sps_admin_visibility_icon($active));
else echo sps_admin_state_icon($ready,$label.(!$row['optional']?' · основной компонент':''));
?></div></li><?php endforeach; ?></ul>
<?php endif; endif; ?></div><?php endif; ?>
<?php require DR.'/templates/admin/end.php';
