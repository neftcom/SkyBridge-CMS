<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
$accessView=$act==='access';
if (!$accessView) {
    require_once DR.'/system/runtime-check.php';
    $runtime=sps_runtime_report();
}
$h='sps_panel_h';
$decode=static fn($value)=>html_entity_decode((string)$value,ENT_QUOTES|ENT_HTML5,'UTF-8');
$select=static function(string $name,array $options,$value) use ($h): string {
    $out='<select name="'.$h($name).'">';
    foreach ($options as $key=>$label) $out.='<option value="'.$h($key).'"'.((string)$key===(string)$value?' selected':'').'>'.$h($label).'</option>';
    return $out.'</select>';
};
$input=static fn($name,$value,$type='text')=>'<input type="'.$h($type).'" name="'.$h($name).'" value="'.$h($value).'" required>';
$revision=sps_admin_settings_revision($Config);
$zones=['default'=>'Настройки сервера'];
foreach (System::getTimeZones() as $zone) $zones[$zone]=$zone;
?>
<section class="content" aria-labelledby="settings-main-heading">
<h2 id="settings-main-heading"><?=cms_h(cms_t($accessView?'admin_login_settings':'settings'))?></h2>
<form method="post" action="setting.php" class="settings-fields">
<?=sps_admin_csrf_input()?>
<input type="hidden" name="act" value="<?=$accessView?'addaccess':'addsetting'?>"><input type="hidden" name="settings_revision" value="<?=$h($revision)?>">
<?php if(!$accessView): ?><div class="settings-grid">
<label>Заголовок сайта <?=$input('header',$decode($Config->header))?></label>
<label>Слоган сайта <?=$input('slogan',$decode($Config->slogan))?></label>
<label>Часовой пояс <?=$select('timeZone',$zones,$Config->timeZone)?><small>Текущее время сайта: <?=$h(date('d.m.Y H:i'))?></small></label>
<label>Главная страница <?=$input('indexPage',$Config->indexPage)?></label>
</div><?php else: ?><fieldset class="settings-grid"><legend><?=cms_h(cms_t('accounts'))?></legend>
<label>Email администратора <?=$input('adminEmail',$Config->adminEmail,'email')?></label>
<label>Пользовательские аккаунты <?=$select('publicAccounts',['1'=>'Разрешены','0'=>'Выключены'],$Config->publicAccounts)?></label>
<label>Самостоятельная регистрация с подтверждением email <?=$select('registration',['0'=>'Выключена','1'=>'Разрешена'],$Config->registration)?></label>
<label>Восстановление пароля пользователей через email <?=$select('userNewPassword',['0'=>'Выключено','1'=>'Разрешено'],$Config->userNewPassword)?><small>Проверьте почтовую доставку PHP до включения. Владелец использует отдельное восстановление.</small></label>
</fieldset><fieldset class="settings-grid"><legend><?=cms_h(cms_t('admin_login_settings'))?></legend>
<label>Вход администратора <?=$select('adminLoginMode',['auto'=>'Общий при включённых аккаунтах','hidden'=>'Всегда закрытый'],$Config->adminLoginMode)?></label>
<label>Закрытый адрес входа <input name="adminLoginSlug" id="admin-login-slug" value="<?=$h($Config->adminLoginSlug)?>" placeholder="login-…">
<small>При скрытом режиме пустой адрес заменяется случайным при сохранении. Запишите адрес после сохранения или сгенерируйте его заранее. Адрес не заменяет пароль и второй фактор. При утрате адреса владелец сервера может выполнить <code>php system/cli/admin-login-path.php</code>.</small></label>
<button type="button" onclick="document.getElementById('admin-login-slug').value='login-'+Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('')">Сгенерировать закрытый адрес</button>
<p>Действующий вход: <code><?=$h(cms_login_owner_return($Config))?></code></p>
<label>Время сеанса администратора <?=$select('timeAuth',['1800'=>'30 минут (рекомендуется)','10800'=>'3 часа','86400'=>'24 часа'],$Config->timeAuth)?><small>Повторный вход обязателен через 24 часа независимо от активности.</small></label>
</fieldset><details class="settings-advanced"><summary>Служебные токены</summary><div class="settings-grid">
<label>Соль служебных токенов <input type="password" name="ticketSalt" value="<?=$h($decode($Config->ticketSalt))?>" autocomplete="off"><small>Меняйте только при необходимости; действующие токены могут стать недействительными.</small></label>
</div></details><?php endif; ?>
<?php if(!$accessView): ?><details class="settings-advanced"><summary>Адреса страниц и производительность</summary><div class="settings-grid">
<label>Разделитель в идентификаторах <?=$select('spaceCharacter',['-'=>'Дефис (-)','_'=>'Подчеркивание (_)','.'=>'Точка (.)'],$Config->spaceCharacter)?></label>
<label>Регистр идентификаторов <?=$select('idToLowerCase',['0'=>'Сохранять','1'=>'Нижний регистр'],$Config->idToLowerCase)?></label>
<label>Слеш в конце адреса <?=$select('slashRule',['1'=>'Перенаправлять без слеша','2'=>'Ошибка 404'],$Config->slashRule)?></label>
<label>GET-параметры <?=$select('uriRule',['1'=>'Разрешать','2'=>'Запрещать'],$Config->uriRule)?></label>
<label>Сжатие GZIP <?=$select('gzip',['0'=>'Выключено','1'=>'Включено'],$Config->gzip)?></label>
<label>Протокол ссылок <?=$select('protocol',['https'=>'HTTPS','http'=>'HTTP'],$Config->protocol)?></label>
<label>Перенаправление HTTP → HTTPS <?=$select('httpsRule',['0'=>'Управляет сервер','1'=>'Включено'],$Config->httpsRule)?></label>
<label>Перенаправление www <?=$select('wwwRule',['0'=>'Управляет сервер','1'=>'На адрес без www'],$Config->wwwRule)?></label>
</div></details>
<details class="settings-advanced"><summary>Диагностика</summary><div class="settings-grid">
<label>Журнал PHP <?=$select('errorReporting',['0'=>'Обычный журнал','1'=>'Подробный журнал (без вывода посетителю)'],$Config->errorReporting)?></label>
</div></details><?php endif; ?>
<div class="page-editor-toolbar"><button type="submit">Сохранить параметры</button></div>
</form></section>

<?php if(!$accessView): ?>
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
<?php endif; ?>
