<?php
require '../system/global.dat';
if ($status!=='admin') {http_response_code(403);exit('Требуется вход в панель управления.');}
$notice='';
if ($_SERVER['REQUEST_METHOD']==='POST' && $act==='switch') {
    sps_admin_post();
    try {
        $id=$_POST['module'] ?? null;$next=$_POST['enable'] ?? null;
        if (!in_array($next,['0','1'],true)) throw new RuntimeException('Выберите действие.');
        Module::setEnabled($id,$next==='1',$next==='0');
        System::notification(($next==='1'?'Включен модуль ':'Отключен модуль ').$id);
        header('Location: modules.php',true,303);exit;
    } catch (Throwable $e) {
        http_response_code(409);
        $notice=$e instanceof RuntimeException?$e->getMessage():'Не удалось сохранить состояние модуля.';
    }
} elseif (!in_array($act,['index','info'],true) || !in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {
    http_response_code(405);exit('Действие недоступно.');
}
$id=$_GET['module'] ?? null;
if ($act==='info' && !Module::exists($id)) {http_response_code(404);exit('Модуль не найден.');}
require DR.'/templates/admin/start.php';
?>
<?php if ($act==='info'): ?><div class="header"><h2><?=sps_panel_h(Module::registry()[$id]['title'])?></h2></div><?php endif;?>
<?php if ($act==='info'): $info=Module::info($id); ?>
<div class="content"><dl class="module-info">
<?php foreach (['Идентификатор'=>$id,'Назначение'=>$info['description'],'Состояние'=>Module::enabled($id)?'Подключен':'Выключен'] as $name=>$v): if ($v==='') continue; ?>
<dt><?=sps_panel_h($name)?></dt><dd><?=sps_panel_h($v)?></dd><?php endforeach;?></dl>
<?php if ($missing=Module::missingHandlers($id)): ?><p role="alert">Отсутствуют файлы: <?=sps_panel_h(implode(', ',$missing))?></p><?php endif;?>
<?php if ($theme=Module::registry()[$id]['theme'] ?? null): ?><p>Каталог оформления: <code><?=sps_panel_h($theme['directory'])?></code></p><p>Макеты: обычная страница, <?=sps_panel_h(implode(', ',$theme['layouts']))?>.</p><?php endif; ?>
<?php if (!Module::enabled($id)): ?><p>Модуль отключен. Для изменения состояния используйте список модулей.</p><?php endif;?></div>
<?php else: ?><div class="content"><?php if ($notice): ?><p role="alert"><?=sps_panel_h($notice)?></p><?php endif;?>
<?php foreach (['Материалы','Каналы и сервисы','Устройство сайта'] as $group): ?>
<section class="module-group"><h2><?=sps_panel_h($group)?></h2><ul class="module-rows">
<?php foreach (Module::registry() as $key=>$def): if ($def['group']!==$group || !empty($def['internal'])) continue;
$installed=Module::exists($key);$active=Module::enabled($key);$missing=$installed?Module::missingHandlers($key):[];
?>
<li><div><?php if ($installed): ?><a href="modules.php?act=info&amp;module=<?=rawurlencode($key)?>"><?=sps_panel_h($def['title'])?></a><?php else: ?><?=sps_panel_h($def['title'])?><?php endif;?></div>
<span><?=$installed?($missing?'Неполный комплект':($active?'Подключен':'Выключен')):'Файлы отсутствуют'?></span>
<div><?php if ($settings=sps_admin_module_settings_url($key)): ?><a href="<?=sps_panel_h($settings)?>">Настройки</a><?php elseif ($key==='file_manager'): ?><a href="setting.php?act=storage&amp;view=upload">Настройки хранилища</a><?php elseif ($key==='site-editor'): ?><a href="setting.php?act=ai">Настройки ИИ</a><?php endif;?>
<?php if ($installed && !empty($def['optional'])) echo sps_admin_button('modules.php',['module'=>$key,'act'=>'switch','enable'=>$active?'0':'1'],$active?'Выключить':'Включить'); ?></div></li>
<?php endforeach;?></ul></section><?php endforeach;?></div><?php endif;?>
<?php require DR.'/templates/admin/end.php';
