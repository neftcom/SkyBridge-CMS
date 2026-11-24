<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (!class_exists('System')) exit; // Запрет прямого доступа

if($status=='admin'){
		
?>
<script>
var iframefiles1 = '<div class="a"><iframe src="iframefiles.php?id=inputimg1" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';
var iframefiles2 = '<div class="a"><iframe src="iframefiles.php?id=inputimg2" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';
var iframefiles3 = '<div class="a"><iframe src="iframefiles.php?id=inputimg3" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';
var iframefiles3 = '<div class="a"><iframe src="iframefiles.php?id=inputimg3" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';
var iframefiles4 = '<div class="a"><iframe src="iframefiles.php?id=inputimg4" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';
var iframefiles5 = '<div class="a"><iframe src="iframefiles.php?id=inputimg5" width="100%" height="300" style="border:0;">Ваш браузер не поддерживает плавающие фреймы!</iframe></div>'+
'<div class="b">'+
'<button type="button" onclick="closewindow(\'window\');">Отмена</button>'+
'</div>';
</script>
<?php

$menu_page = '
 <a href="module.php?module=sps-expert">Общие настройки</a>
 | <a href="module.php?module=sps-expert&act=dop">Дополнительные настройки</a>
';
// =========================================== Общие настройки
if($act=='index'){
		
echo'<div class="header"><h1>Настройки шаблона</h1></div>
<div class="menu_page"> 
'.$menu_page.'
</div>
<div class="content">
<h2>Общие настройки</h2>

<form name="settingform" action="module.php?module=sps-expert" method="post">
<INPUT TYPE="hidden" NAME="act" VALUE="settings">'.sps_admin_csrf_input().'

<table class="tblform">
<tr>
<td>Яндекс верификация:</td>
<td><textarea name="metaY" rows="20" cols="100" style="width: 380px;height:70px;">'.htmlspecialchars($Config->metaY,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</textarea></td>
</tr>
<tr>
<td>Ссылка на Favicon (svg):</td>
<td><input type="text" style="width:320px;" name="linkFavicon1" value="'.$Config->linkFavicon1.'" id="inputimg1" size="50">
<button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles1);">Выбрать файл</button>
</td>
</tr>
<tr>
<td>Favicon:</td>
<td>
<img src="'.$Config->linkFavicon1.'" alt="" id="img1" style="max-width:120px;border:1px solid #ccc;background:#eee;">
</td>
</tr>
<tr>
<td>Ссылка на Favicon (png):</td>
<td><input type="text" style="width:225px;" name="linkFavicon2" value="'.$Config->linkFavicon2.'" id="inputimg2" size="50">
<button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles2);">Выбрать файл</button>
</td>
</tr>
<tr>
<td>Favicon:</td>
<td>
<img src="'.$Config->linkFavicon2.'" alt="" id="img2" style="max-width:120px;border:1px solid #ccc;background:#eee;">
</td>
</tr>
<tr>
<td>Ссылка на изображение логотипа:</td>
<td><input type="text" style="width:225px;" name="linkLogo" value="'.$Config->linkLogo.'" id="inputimg3" size="50">
<button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles3);">Выбрать файл</button>
</td>
</tr>
<tr>
<td>Фото логотипа:</td>
<td>
<img src="'.$Config->linkLogo.'" alt="" id="img3" style="max-width:380px;border:1px solid #ccc;background:#eee;">
</td>
</tr>
<tr>
<td>Заголовок баннера:</td>
<td><input type="text" name="headerBanner" value="'.$Config->headerBanner.'" size="50"></td>
</tr>
<tr>
<td>Титр заголовка:</td>
<td><textarea name="titrBanner" rows="20" cols="100" style="width: 380px;height:70px;">'.htmlspecialchars($Config->titrBanner,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</textarea></td>
</tr>
<tr>
<td>Текст в кнопке:</td>
<td><input type="text" name="txtBtn" value="'.$Config->txtBtn.'" size="50"></td>
</tr>
<tr>
<td>Ссылка на изображение баннера 1:</td>
<td><input type="text" style="width:320px;" name="imgBanner1" value="'.$Config->imgBanner1.'" id="inputimg4" size="50">
<button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles4);">Выбрать файл</button>
</td>
</tr>
<tr>
<td>Фото баннера 1:</td>
<td>
<img src="'.$Config->imgBanner1.'" alt="" id="img4" style="max-width:380px;border:1px solid #ccc;background:#eee;">
</td>
</tr>
<tr>
<td>Ссылка на изображение баннера 2:</td>
<td><input type="text" style="width:320px;" name="imgBanner2" value="'.$Config->imgBanner2.'" id="inputimg5" size="50">
<button type="button" onClick="openwindow(\'window\', 750, \'auto\', iframefiles5);">Выбрать файл</button>
</td>
</tr>
<tr>
<td>Фото баннера 2:</td>
<td>
<img src="'.$Config->imgBanner2.'" alt="" id="img5" style="max-width:380px;border:1px solid #ccc;background:#eee;">
</td>
</tr>
<tr>
<td>Адрес:</td>
<td><textarea name="address" rows="20" cols="100" style="width: 380px;height:70px;">'.htmlspecialchars($Config->address,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</textarea></td>
</tr>
<tr>
<td>Номер телефона:</td>
<td><input type="text" name="numberPhone" value="'.$Config->numberPhone.'" size="50"></td>
</tr>
<tr>
<td>Email:</td>
<td><input type="text" name="emailAddress" value="'.$Config->emailAddress.'" size="50"></td>
</tr>
<tr>
<td>Карта API:</td>
<td><textarea name="mapsAPI" rows="20" cols="100" style="width: 600px;height:400px;">'.htmlspecialchars($Config->mapsAPI,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</textarea></td>
</tr>
<tr>
<td>Текст в кнопке:</td>
<td><input type="text" name="txtBtn2" value="'.$Config->txtBtn2.'" size="50"></td>
</tr>
<tr>
<td>&nbsp;</td>
<td><input type="submit" name="" value="Сохранить"></td>
</tr>
</table>
</form>

</div>';
}

if($act=='settings'){


$Config->metaY = $_POST['metaY'];
$Config->linkFavicon1 = htmlspecialchars(specfilter($_POST['linkFavicon1']));
$Config->linkFavicon2 = htmlspecialchars(specfilter($_POST['linkFavicon2']));
$Config->linkLogo = htmlspecialchars(specfilter($_POST['linkLogo']));
$Config->headerBanner = $_POST['headerBanner'];
$Config->titrBanner = $_POST['titrBanner'];
$Config->txtBtn = htmlspecialchars(specfilter($_POST['txtBtn']));
$Config->imgBanner1 = htmlspecialchars(specfilter($_POST['imgBanner1']));
$Config->imgBanner2 = htmlspecialchars(specfilter($_POST['imgBanner2']));
$Config->address = htmlspecialchars(specfilter($_POST['address']));
$Config->numberPhone = htmlspecialchars(specfilter($_POST['numberPhone']));
$Config->emailAddress = htmlspecialchars(specfilter($_POST['emailAddress']));
$Config->mapsAPI = $_POST['mapsAPI'];
$Config->txtBtn2 = htmlspecialchars(specfilter($_POST['txtBtn2']));

if(System::saveConfig($Config)){
echo '<div class="msg">Настройки успешно сохранены</div>';
System::notification('Изменены настройки шаблона', 'g');
}else{
echo'<div class="msg">Ошибка при сохранении настроек</div>';
System::notification('Ошибка при сохранении настроек шаблона', 'r');
}
		
?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=sps-expert\';', 3000);
</script>
<?php
}

if($act=='dop'){

echo'<div class="header"><h1>Настройки шаблона</h1></div>
<div class="menu_page">
'.$menu_page.'
</div>
<div class="content">
<h2>Дополнительные настройки</h2>

<form name="settingform" action="module.php?module=sps-expert" method="post">
<INPUT TYPE="hidden" NAME="act" VALUE="adddop">'.sps_admin_csrf_input().'

<table class="tblform">
<tr>
<td>Блок HTML в верху страницы:</td>
<td><textarea name="blockUp" rows="20" cols="100" style="width: 380px;height:190px;">'.htmlspecialchars($Config->blockUp,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</textarea>
<br><span class="comment">Блок выводится между тегами head</span>
</td>
</tr>
<tr>
<td>Блок HTML внизу страницы:</td>
<td><textarea name="blockDown" rows="20" cols="100" style="width: 380px;height:190px;">'.htmlspecialchars($Config->blockDown,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</textarea>
<br><span class="comment">Блок выводится перед закрывающим тегом body</span>
</td>
</tr>
<tr>
<td>&nbsp;</td>
<td><input type="submit" name="" value="Сохранить"></td>
</tr>
</table>
</form>	
</div>';	
}
// =========================================== Обработчик дополнительных настроек
if($act=='adddop'){

$Config->blockUp = $_POST['blockUp'];
$Config->blockDown = $_POST['blockDown'];


if(System::saveConfig($Config)){
echo '<div class="msg">Настройки успешно сохранены</div>';
System::notification('Изменены настройки шаблона', 'g');
}else{
echo'<div class="msg">Ошибка при сохранении настроек</div>';
System::notification('Ошибка при сохранении настроек шаблона', 'r');
}
		
?>
<script type="text/javascript">
setTimeout('window.location.href = \'module.php?module=sps-expert&act=dop\';', 3000);
</script>
<?php
}

}
?>
<script type="text/javascript">
var inputimg1 = document.getElementById('inputimg1');
var lastinputimg = inputimg1.value;
setInterval(function(){
if (inputimg1.value != lastinputimg) {
document.getElementById('img1').src = inputimg1.value;
lastinputimg = inputimg1.value;
}
}, 500);
var inputimg2 = document.getElementById('inputimg2');
var lastinputimg = inputimg2.value;
setInterval(function(){
if (inputimg2.value != lastinputimg) {
document.getElementById('img2').src = inputimg2.value;
lastinputimg = inputimg2.value;
}
}, 500);
var inputimg3 = document.getElementById('inputimg3');
var lastinputimg = inputimg3.value;
setInterval(function(){
if (inputimg3.value != lastinputimg) {
document.getElementById('img3').src = inputimg3.value;
lastinputimg = inputimg3.value;
}
}, 500);
var inputimg4 = document.getElementById('inputimg4');
var lastinputimg = inputimg4.value;
setInterval(function(){
if (inputimg4.value != lastinputimg) {
document.getElementById('img4').src = inputimg4.value;
lastinputimg = inputimg4.value;
}
}, 500);
var inputimg5 = document.getElementById('inputimg5');
var lastinputimg = inputimg5.value;
setInterval(function(){
if (inputimg5.value != lastinputimg) {
document.getElementById('img5').src = inputimg5.value;
lastinputimg = inputimg5.value;
}
}, 500);
</script>