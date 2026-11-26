<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once DR.'/system/runtime-check.php';
$runtime=sps_runtime_report();
$h='sps_panel_h';
$decode=static fn($value)=>html_entity_decode((string)$value,ENT_QUOTES|ENT_HTML5,'UTF-8');
$select=static function(string $name,array $options,$value) use ($h): string {
    $out='<select name="'.$h($name).'">';
    foreach ($options as $key=>$label) $out.='<option value="'.$h($key).'"'.((string)$key===(string)$value?' selected':'').'>'.$h($label).'</option>';
    return $out.'</select>';
};
$input=static fn($name,$value,$type='text')=>'<input type="'.$h($type).'" name="'.$h($name).'" value="'.$h($value).'" required>';
$theme=sps_site_template_current($Config->template);
$themes=sps_site_template_catalog();
$revision=sps_admin_settings_revision($Config);
$editors=['0'=>'Без визуального редактора'];
foreach (Module::registry() as $id=>$def) if (Module::isWysiwyg($id)) $editors[$id]=$def['title'];
$zones=['default'=>'Настройки сервера'];
foreach (System::getTimeZones() as $zone) $zones[$zone]=$zone;
?>
<section class="content" aria-labelledby="settings-theme-heading">
<h2 id="settings-theme-heading">Оформление сайта</h2>
<form method="post" action="setting.php" class="settings-theme-form">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="apply-template"><input type="hidden" name="settings_revision" value="<?=$h($revision)?>">
<label>Шаблон сайта <?=$select('template',array_map(static fn($entry)=>$entry['label'],$themes),$theme)?></label>
<button type="submit"<?=!$themes?' disabled':''?>>Применить</button>
</form>
<?php if (isset($themes[$theme])): ?><p class="comment">Каталог: <code><?=$h($themes[$theme]['directory'])?></code>. Переключение меняет оформление всех публичных страниц, но не материалы, адреса, ключи и настройки доступа. Главная и контакты сохраняют свои макеты.</p><p><a href="module.php?module=sps-expert">Логотип, баннеры и контакты</a></p><?php else: ?><p role="alert">Нет установленных шаблонов. Проверьте комплект файлов сайта.</p><?php endif; ?>
</section>
<section class="content" aria-labelledby="settings-main-heading">
<h2 id="settings-main-heading">Основные параметры</h2>
<form method="post" action="setting.php" class="settings-fields">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="addsetting"><input type="hidden" name="settings_revision" value="<?=$h($revision)?>">
<div class="settings-grid">
<label>Заголовок сайта <?=$input('header',$decode($Config->header))?></label>
<label>Слоган сайта <?=$input('slogan',$decode($Config->slogan))?></label>
<label>Email администратора <?=$input('adminEmail',$Config->adminEmail,'email')?></label>
<label>Часовой пояс <?=$select('timeZone',$zones,$Config->timeZone)?><small>Текущее время сайта: <?=$h(date('d.m.Y H:i'))?></small></label>
<label>Визуальный редактор <?=$select('wysiwyg',$editors,$Config->wysiwyg)?></label>
<label>Главная страница <?=$input('indexPage',$Config->indexPage)?></label>
</div>
<details class="settings-advanced"><summary>Адреса страниц и производительность</summary><div class="settings-grid">
<label>Разделитель в идентификаторах <?=$select('spaceCharacter',['-'=>'Дефис (-)','_'=>'Подчеркивание (_)','.'=>'Точка (.)'],$Config->spaceCharacter)?></label>
<label>Регистр идентификаторов <?=$select('idToLowerCase',['0'=>'Сохранять','1'=>'Нижний регистр'],$Config->idToLowerCase)?></label>
<label>Слеш в конце адреса <?=$select('slashRule',['1'=>'Перенаправлять без слеша','2'=>'Ошибка 404'],$Config->slashRule)?></label>
<label>GET-параметры <?=$select('uriRule',['1'=>'Разрешать','2'=>'Запрещать'],$Config->uriRule)?></label>
<label>Сжатие GZIP <?=$select('gzip',['0'=>'Выключено','1'=>'Включено'],$Config->gzip)?></label>
<label>Протокол ссылок <?=$select('protocol',['https'=>'HTTPS','http'=>'HTTP'],$Config->protocol)?></label>
<label>Перенаправление HTTP → HTTPS <?=$select('httpsRule',['0'=>'Управляет сервер','1'=>'Включено'],$Config->httpsRule)?></label>
<label>Перенаправление www <?=$select('wwwRule',['0'=>'Управляет сервер','1'=>'На адрес без www'],$Config->wwwRule)?></label>
</div></details>
<details class="settings-advanced"><summary>Безопасность и служебные настройки</summary><div class="settings-grid">
<label>Время сеанса администратора <?=$select('timeAuth',['1800'=>'30 минут (рекомендуется)','10800'=>'3 часа','86400'=>'24 часа','259200'=>'3 дня','32000000'=>'Около года (не рекомендуется)'],$Config->timeAuth)?><small>Долгие сеансы повышают риск доступа с оставленного устройства.</small></label>
<label>Журнал PHP <?=$select('errorReporting',['0'=>'Обычный журнал','1'=>'Подробный журнал (без вывода посетителю)'],$Config->errorReporting)?></label>
<label>Соль служебных токенов <input type="password" name="ticketSalt" value="<?=$h($decode($Config->ticketSalt))?>" autocomplete="off"><small>Меняйте только при необходимости; действующие токены могут стать недействительными.</small></label>
</div></details>
<div class="page-editor-toolbar"><button type="submit">Сохранить параметры</button></div>
</form></section>

<section class="content" aria-labelledby="runtime-heading">
<h2 id="runtime-heading">Среда PHP</h2>
<p><strong>PHP <?=$h($runtime['version'])?></strong> · <?=$h($runtime['sapi'])?>.
<?=$runtime['ready']?'Основные требования выполнены.':'Требуется настройка среды.'?></p>
<details class="settings-advanced"><summary>Проверка готовности к PHP 8.4</summary>
<p class="comment">Проверяется среда, обслуживающая эту страницу, а не версия PHP в командной строке. Настройки сервера не меняются.</p>
<table><thead><tr><th>Проверка</th><th>Состояние</th><th>Пояснение</th></tr></thead><tbody>
<?php foreach ($runtime['checks'] as $check): ?>
<tr><td><?=$h($check['label'])?></td><td><?=$h(['ok'=>'Готово','warn'=>'Проверить','error'=>'Требуется настройка'][$check['status']])?></td><td><?=$h($check['detail'])?></td></tr>
<?php endforeach; ?>
</tbody></table>
<p class="comment">Для CLI и полной приемки: <code>php system/cli/runtime-check.php --release</code>. TLS, исходящие API, почтовая доставка и права хранилища проверяются отдельно.</p>
</details>
</section>
