<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/settings-records.php';
require_once DR.'/templates/sps-expert/chrome.php';
$h='sps_panel_h';$url='module.php?module=sps-expert';
$group=in_array($act,['dop','adddop'],true)?'advanced':'main';
$view=$group==='advanced'?'&act=dop':'';
$notice='';
try {
    if (in_array($act,['settings','adddop'],true)) {
        sps_admin_post();
        $next=sps_theme_settings_update($Config,$group,$_POST);
        if (!System::saveConfig($next)) throw new RuntimeException('Не удалось сохранить настройки. Откройте форму заново.');
        $_SESSION['theme_notice']='Настройки оформления сохранены.';
        System::notification('Изменены настройки оформления сайта','g');
        header('Location: '.$url.$view,true,303);exit;
    }
    if (isset($_SESSION['theme_notice'])) {$notice=$_SESSION['theme_notice'];unset($_SESSION['theme_notice']);}
} catch (InvalidArgumentException|RuntimeException $error) {
    http_response_code($error instanceof InvalidArgumentException?422:409);
    echo '<p role="alert">'.$h($error->getMessage()).'</p>';
}
$input=static fn($name,$label,$type='text')=>'<label>'.$h($label).'<input type="'.$h($type).'" name="'.$h($name).'" value="'.$h(sps_theme_settings_display($Config,$name)).'"></label>';
$textarea=static fn($name,$label,$rows=3)=>'<label>'.$h($label).'<textarea name="'.$h($name).'" rows="'.$rows.'">'.$h(sps_theme_settings_display($Config,$name)).'</textarea></label>';
$image=static function($name,$label,$scope,$number) use($Config,$h) {
    $value=sps_theme_settings_display($Config,$name);
    $preview=sps_chrome_image($value);
    if (str_starts_with($preview,'/files/')) $preview='/vid/media-preview.php?path='.rawurlencode($preview);
    $id='inputimg'.$number;
    return '<div class="sps-catalog-media"><label>'.$h($label).'<input type="text" name="'.$h($name).'" id="'.$id.'" data-preset-scope="'.$h($scope).'" value="'.$h($value).'"></label>'
        .'<button type="button" data-image-field="'.$id.'">Из файлов сайта</button> <button type="button" data-clear-field="'.$id.'">Очистить</button>'
        .'<img id="img'.$number.'" alt="" class="sps-catalog-preview"'.($preview!==''?' src="'.$h($preview).'"':' hidden').'></div>';
};
?>
<?php if ($notice!==''): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<section class="content"><form method="post" action="<?=$h($url)?>" data-sps-catalog-editor class="settings-fields">
<?=sps_admin_csrf_input()?><input type="hidden" name="act" value="<?=$group==='advanced'?'adddop':'settings'?>">
<input type="hidden" name="theme_revision" value="<?=$h(sps_theme_settings_revision($Config,$group))?>">
<div class="page-editor-toolbar"><button type="submit">Сохранить</button><a href="setting.php">Основные настройки сайта</a></div>
<?php if ($group==='main'): ?>
<h2>Фирменное оформление</h2>
<?=$image('linkLogo','Логотип','logo',3)?>
<?=$image('linkFavicon1','Первый значок сайта','favicon-svg',1)?>
<?=$image('linkFavicon2','Второй значок сайта','favicon-png',2)?>
<h2>Главная страница</h2><div class="settings-grid">
<?=$input('headerBanner','Заголовок баннера')?>
<?=$textarea('titrBanner','Подзаголовок')?>
<?=$input('txtBtn','Текст кнопки консультации')?>
</div>
<?=$image('imgBanner1','Баннер для широкого экрана','banner',4)?>
<?=$image('imgBanner2','Баннер для мобильного экрана','banner',5)?>
<p class="comment">При автоматическом выборе используются иллюстрации из библиотеки главной. Можно явно выбрать одну из них или собственную фотографию.</p>
<h2>Контакты</h2><div class="settings-grid">
<?=$input('address','Адрес')?>
<?=$input('numberPhone','Телефон','tel')?>
<?=$input('emailAddress','Email','email')?>
<?=$input('txtBtn2','Текст кнопки обращения')?>
</div>
<details class="settings-advanced"><summary>Проверка сайта и интеграция карты</summary>
<p class="comment">HTML доверенных интеграций. Код выводится на публичном сайте.</p>
<?=$textarea('metaY','Метка проверки сайта')?>
<?=$textarea('mapsAPI','HTML карты',6)?>
</details>
<?php else: ?>
<h2>Дополнительные HTML-вставки</h2>
<p>Служебный код добавляется на публичные страницы. Используйте только проверенные интеграции; вставки могут выполнять JavaScript.</p>
<?=$textarea('blockUp','Внутри head',8)?>
<?=$textarea('blockDown','Перед закрывающим body',8)?>
<?php endif; ?>
<div class="page-editor-toolbar"><button type="submit">Сохранить</button></div>
</form></section><script src="/modules/site-editor/editor-guard.js?v=3" defer></script>
