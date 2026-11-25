<?php
if (!defined('DR') || ($status ?? '')!=='admin') {http_response_code(403);exit;}

if (!class_exists('System')) exit; // Запрет прямого доступа

if($status=='admin'){
		
?>

<?php

// =========================================== Общие настройки
if($act=='index'){
		
echo'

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
<td><input type="text" style="width:320px;" name="linkFavicon1" value="'.$Config->linkFavicon1.'" id="inputimg1" data-preset-scope="favicon-svg" size="50">
<button type="button" data-image-field="inputimg1">Из файлов сайта</button>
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
<td><input type="text" style="width:225px;" name="linkFavicon2" value="'.$Config->linkFavicon2.'" id="inputimg2" data-preset-scope="favicon-png" size="50">
<button type="button" data-image-field="inputimg2">Из файлов сайта</button>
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
<td><input type="text" style="width:225px;" name="linkLogo" value="'.$Config->linkLogo.'" id="inputimg3" data-preset-scope="logo" size="50">
<button type="button" data-image-field="inputimg3">Из файлов сайта</button>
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
<td><input type="text" style="width:320px;" name="imgBanner1" value="'.$Config->imgBanner1.'" id="inputimg4" data-preset-scope="banner" size="50">
<button type="button" data-image-field="inputimg4">Из файлов сайта</button>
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
<td><input type="text" style="width:320px;" name="imgBanner2" value="'.$Config->imgBanner2.'" id="inputimg5" data-preset-scope="banner" size="50">
<button type="button" data-image-field="inputimg5">Из файлов сайта</button>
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

echo'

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
