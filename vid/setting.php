<?php
require('../system/global.dat');
require(DR.'/templates/admin/start.php');

if($status=='admin'){
    if ($act==='storage') require DR.'/vid/include/storage.php';
    if ($act==='text-files') require DR.'/vid/include/text-files.php';
    if ($act==='backups') require DR.'/vid/include/backups.php';
    if ($act==='factor') require DR.'/vid/include/factor.php';
    if ($act==='ai') require DR.'/modules/site-editor/settings.php';
    if (in_array($act,['addsetting','addpass'],true)) sps_admin_post();
	if($act=='index'){
?>
<script type="text/javascript">
var template = '<div class="a"><div style="min-height: 111px; max-height: 221px; overflow: auto;"><?php
$listModules = System::listModules();
foreach($listModules as $value){
		
		
		if(Module::isTemlate($value)){
			if(($skr = Module::skrTemlate($value)) === false){
				$skr = '/templates/admin/assets/noimgtemplate.png';
			}
			$info = Module::info($value);
			echo'<div style="clear: both; height: 40px; border: 1px solid #e5e5e5; background-color: #f9f9f9; margin: 1px 1px; padding: 6px;"><img style="float:left; margin: 0 6px 0 0;" src="'.$skr.'" width="60" height="40" alt="">'.$info['name'].'<a class="button0" style="float: right; margin: 0px;" href="javascript:void(0);" onclick="document.getElementById(\\\'template\\\').value = \\\''.$value.'\\\'; document.getElementById(\\\'name_template\\\').value = \\\''.$info['name'].'\\\'; closewindow(\\\'window\\\');">Выбрать</a></div>';
		}
}
?></div></div>'+
'<div class="b" style="clear:both;">'+
'<button type="button" onclick="closewindow(\'window\');">Закрыть</button>'+
'</div>';

var badchoice = '<div class="a"><span class="r">Внимание!</span> Даже через длительный промежуток времени, любой пользователь данного устройства будет считаться администратором</div>'+
'<div class="b">'+
'<button type="button" onclick="closewindow(\'window\');">Закрыть</button>'+
'</div>';

function random(n)
{
	var r = '';
	var arr = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
	var al = arr.length
	for( var i=0; i < n; i++ ){
		var value = new Uint8Array(1);
		do { window.crypto.getRandomValues(value); } while (value[0] >= 256 - 256 % al);
		r += arr[value[0] % al];
	}
	return r;
}

</script>
<?php
		$info = Module::info($Config->template);
		echo'
		<div class="header">
			<h1>Настройки</h1>
		</div>
		<div class="menu_page">
			<a class="link" href="setting.php?">Основные настройки системы</a>
			<a class="link" href="setting.php?act=storage">Хранилище</a>
			<a class="link" href="setting.php?act=text-files">Служебные файлы сайта</a>
			<a class="link" href="setting.php?act=backups">Резервные копии</a>
			<a class="link" href="setting.php?act=factor">Защита входа</a>
			<a class="link" href="setting.php?act=ai">Подключение ИИ</a>
			<a class="link" href="setting.php?act=pass">Смена пароля администратора</a>
		</div>
		
		<div class="content">
		
		<form name="settingform" action="setting.php?" method="post">'.sps_admin_csrf_input().'
		<INPUT TYPE="hidden" NAME="act" VALUE="addsetting">
		<INPUT TYPE="hidden" name="template" id="template" VALUE="'.$Config->template.'">
		
		<table class="tblform">
		<tr>
			<td>Заголовок сайта:</td>
			<td><input type="text" name="header" value="'.$Config->header.'" size="50"></td>
		</tr>
		
		<tr>
			<td>Слоган сайта:</td>
			<td><input type="text" name="slogan" value="'.$Config->slogan.'" size="50"></td>
		</tr>
		
		<tr>
			<td>Шаблон сайта:</td>
			<td><input style="width: 220px; background-color: #ccc; text-align: center;" type="text" name="name_template" id="name_template" value="'.$info['name'].'" size="50" readonly> &nbsp; <a href="javascript:void(0);" onclick="openwindow(\'window\', 600, \'auto\', template);">Выбрать шаблон</a></td>
		</tr>
		
		<tr>
			<td>Временная зона работы сайта:</td>
			<td>
				<SELECT NAME="timeZone" style="">';
				$timezones = System::getTimeZones();
				echo'<OPTION VALUE="default" '.($Config->timeZone == 'default'?'selected':'').'>Использовать настройки сервера';
				foreach($timezones as $value){
					echo'<OPTION VALUE="'.$value.'" '.($Config->timeZone == $value?'selected':'').'>'.$value;
				}
				echo'</SELECT><br><span class="comment">Текущее дата и время сайта: '.date("d.m.Y H:i").'</span>
			</td>
		</tr>
		
		
		
		<tr>
			<td>Визуальный редактор:</td>
			<td>
				<SELECT NAME="wysiwyg">';
				echo'<OPTION VALUE="0" '.($Config->wysiwyg == '0'?'selected':'').'>Без визуального редактора';
				foreach($listModules as $value){
					if(Module::isWysiwyg($value)){
						$info = Module::info($value);
						echo'<OPTION VALUE="'.$value.'" '.($Config->wysiwyg == $value?'selected':'').'>'.$info['name'].' '.$info['version'];
					}
				}
				echo'</SELECT>
			</td>
		</tr>



		<tr>
			<td>Символ пробела идентификаторов:</td>
			<td><input type="text" name="spaceCharacter" value="'.$Config->spaceCharacter.'" maxlength="1">
			<br><span class="comment">Символ пробела идентификаторов при генерации из заголовков</span>
			</td>
		</tr>



		<tr>
			<td>Регистр идентификаторов при генерации:</td>
			<td>
				<SELECT NAME="idToLowerCase">
					<OPTION VALUE="0" '.($Config->idToLowerCase == '0'?'selected':'').'>Оставлять как есть
					<OPTION VALUE="1" '.($Config->idToLowerCase == '1'?'selected':'').'>Переводить все символы в нижний регистр
				</SELECT>
			</td>
		</tr>



		<tr>
			<td>Правила ссылок со слешем в конце:</td>
			<td>
				<SELECT NAME="slashRule">';
				if($Config->slashRule == '1'){
					echo'<OPTION VALUE="1" selected>Перенаправлять на ту же ссылку но без слеша';
					echo'<OPTION VALUE="2">Показывать ошибку 404 (Страница не найдена)';
				}else{
					echo'<OPTION VALUE="2" selected>Показывать ошибку 404 (Страница не найдена)';
					echo'<OPTION VALUE="1">Перенаправлять на ту же ссылку но без слеша';
				}
				echo'</SELECT>
			</td>
		</tr>
		<tr>
			<td>Правила GET параметров в адресах:</td>
			<td>
				<SELECT NAME="uriRule">';
				if($Config->uriRule == '1'){
					echo'<OPTION VALUE="1" selected>Разрешить работу произвольных GET параметров';
					echo'<OPTION VALUE="2">Запретить произвольные GET параметры';
				}else{
					echo'<OPTION VALUE="2" selected>Запретить произвольные GET параметры';
					echo'<OPTION VALUE="1">Разрешить работу произвольных GET параметров';
				}
				echo'</SELECT>
			</td>
		</tr>
		
		<tr>
			<td>GZIP Сжатие страниц:</td>
			<td>
				<SELECT NAME="gzip">';
				if($Config->gzip == '1'){
					echo'<OPTION VALUE="1" selected>Включено';
					echo'<OPTION VALUE="0">Отключено';
				}else{
					echo'<OPTION VALUE="0" selected>Отключено';
					echo'<OPTION VALUE="1">Включено';
				}
				echo'</SELECT>
			</td>
		</tr>
		
		
		<tr>
			<td>Время сохранения авторизации:</td>
			<td>
				<SELECT NAME="timeAuth" id="sel" onchange="if(document.getElementById(\'sel\').value == 32000000) openwindow(\'window\', 600, \'auto\', badchoice);">
					<OPTION VALUE="1800" '.($Config->timeAuth == '1800'?'selected':'').'>30 минут (Рекомендуется)
					<OPTION VALUE="10800" '.($Config->timeAuth == '10800'?'selected':'').'>3 часа
					<OPTION VALUE="86400" '.($Config->timeAuth == '86400'?'selected':'').'>24 часа
					<OPTION VALUE="259200" '.($Config->timeAuth == '259200'?'selected':'').'>3 дня (Не рекомендуется)
					<OPTION VALUE="32000000" '.($Config->timeAuth == '32000000'?'selected':'').'>Всегда (Очень опасно)
				</SELECT><br><span class="comment">Чем меньше значение, тем безопасней</span>
			</td>
		</tr>
		
		<tr>
			<td>Протокол формирования ссылок:</td>
			<td>
				<SELECT NAME="protocol">
					<OPTION VALUE="http" '.($Config->protocol == 'http'?'selected':'').'>http
					<OPTION VALUE="https" '.($Config->protocol == 'https'?'selected':'').'>https
				</SELECT><br><span class="comment">Используется для статических данных, например переадресаций.</span>
			</td>
		</tr>

		<tr>
			<td>Правила переадресации с http на https:</td>
			<td>
				<SELECT NAME="httpsRule">
					<OPTION VALUE="0" '.($Config->httpsRule == '0'?'selected':'').'>Не переадресовывать, оставить на усмотрение сервера
					<OPTION VALUE="1" '.($Config->httpsRule == '1'?'selected':'').'>Переадресовывать с протокола http на https
				</SELECT><br><span class="comment">Если есть возможность настроить переадресацию в панели сервера, то лучше это сделать там.</span>
			</td>
		</tr>

		<tr>
			<td>Правила переадресации с www домена:</td>
			<td>
				<SELECT NAME="wwwRule">
					<OPTION VALUE="0" '.($Config->wwwRule == '0'?'selected':'').'>Не переадресовывать, оставить на усмотрение сервера
					<OPTION VALUE="1" '.($Config->wwwRule == '1'?'selected':'').'>Переадресовывать с домена www на домен без www
				</SELECT><br><span class="comment">Если есть возможность настроить переадресацию в панели сервера, то лучше это сделать там.</span>
			</td>
		</tr>

		


		<tr>
			<td>Соль для шифрования:</td>
			<td>
				<input type="text" name="ticketSalt" id="salt" value="'.$Config->ticketSalt.'" size="50"><br>
				<a href="javascript:void(0);" onclick="document.getElementById(\'salt\').value = random(16)">Сгенерировать новую соль</a>
			</td>
		</tr>
		
		<tr>
			<td>Идентификатор главной страницы:</td>
			<td><input type="text" name="indexPage" value="'.$Config->indexPage.'" size="50"></td>
		</tr>

		
		
		<tr>
			<td>Email администратора:</td>
			<td><input type="text" name="adminEmail" value="'.$Config->adminEmail.'" size="50"></td>
		</tr>
		
		<tr>
			<td>Отображение PHP ошибок:</td>
			<td>
				<SELECT NAME="errorReporting">
					<OPTION VALUE="0" '.($Config->errorReporting == '0'?'selected':'').'>Не отображать PHP ошибки (Рекомендуется)
					<OPTION VALUE="1" '.($Config->errorReporting == '1'?'selected':'').'>Отображать все PHP ошибки (Только для отладки)
				</SELECT><br><span class="comment">Включение вывода PHP ошибок может потребоваться для разработки модулей или поиска ошибок.</span>
			</td>
		</tr>
		
		<tr>
			<td>&nbsp;</td>
			<td><input type="submit" name="" value="Сохранить"></td>
		</tr>
		</table>
		</form>
		</div>
		';
	}
	
	if($act=='pass'){
		echo'
		<div class="header">
			<h1>Настройки</h1>
		</div>
		<div class="menu_page">
			<a class="link" href="setting.php?">Основные настройки системы</a>
			<a class="link" href="setting.php?act=storage">Хранилище</a>
			<a class="link" href="setting.php?act=text-files">Служебные файлы сайта</a>
			<a class="link" href="setting.php?act=backups">Резервные копии</a>
			<a class="link" href="setting.php?act=factor">Защита входа</a>
			<a class="link" href="setting.php?act=ai">Подключение ИИ</a>
			<a class="link" href="setting.php?act=pass">Смена пароля администратора</a>
			
		</div>
		<div class="content">
		
		<form name="settingform" action="setting.php?" method="post">'.sps_admin_csrf_input().'
		<INPUT TYPE="hidden" NAME="act" VALUE="addpass">
		<table class="tblform">
		<tr>
			<td>Текущий пароль администратора</td>
            <td><input type="password" name="current_password" autocomplete="current-password" required></td>
        </tr>
        <tr><td>Новый пароль администратора</td>
			<td><input type="password" name="new_cfg_password" autocomplete="new-password" required value="" size="50"></td>
		</tr>
		<tr>
			<td>&nbsp;</td>
			<td><input type="submit" name="" value="Сохранить"></td>
		</tr>
		</table>
		</form>
		</div>
		';
		
		
	
	}
	
	if($act=='addsetting'){
        if (!Module::isTemlate($_POST['template'] ?? null) || (($_POST['wysiwyg'] ?? '')!=='0' && !Module::isWysiwyg($_POST['wysiwyg'] ?? null))) {
            http_response_code(422);echo '<p role="alert">Выберите установленный шаблон и редактор.</p>';require DR.'/templates/admin/end.php';return;
        }
		if( ($_POST['header'] == '') ||
			($_POST['slogan'] == '')||
			($_POST['adminEmail'] == '')||
			($_POST['indexPage'] == '')){
			echo'<div class="msg">Не все поля заполнены</div>';
		}else{
			$Config->version = htmlspecialchars(specfilter($version));
			
			$Config->template = htmlspecialchars(specfilter($_POST['template']));
			$Config->header = htmlspecialchars(specfilter($_POST['header']));
			$Config->slogan = htmlspecialchars(specfilter($_POST['slogan']));
			
			$Config->wysiwyg = htmlspecialchars(specfilter($_POST['wysiwyg']));
			$Config->timeZone = htmlspecialchars(specfilter($_POST['timeZone']));
			$Config->slashRule = (int) htmlspecialchars(specfilter($_POST['slashRule']));
			$Config->gzip = (int) htmlspecialchars(specfilter($_POST['gzip']));
			$Config->adminEmail = htmlspecialchars(specfilter($_POST['adminEmail']));
			// $Config->adminStyleFile = htmlspecialchars(specfilter($_POST['adminStyleFile'])); // 5.1.0 удалено 
			$Config->timeAuth = (int) htmlspecialchars(specfilter($_POST['timeAuth']));
			$Config->ticketSalt = htmlspecialchars(specfilter($_POST['ticketSalt']));
			$Config->uriRule = (int) htmlspecialchars(specfilter($_POST['uriRule']));
			$Config->protocol = htmlspecialchars(specfilter($_POST['protocol']));
			
			$Config->httpsRule = (int) htmlspecialchars(specfilter($_POST['httpsRule']));
			$Config->wwwRule = (int) htmlspecialchars(specfilter($_POST['wwwRule']));
			$Config->errorReporting = (int) htmlspecialchars(specfilter($_POST['errorReporting']));
			$Config->idToLowerCase = (int) htmlspecialchars(specfilter($_POST['idToLowerCase']));
			$Config->spaceCharacter = htmlspecialchars(specfilter($_POST['spaceCharacter']));

			$Config->indexPage = Page::exists($_POST['indexPage']) ? $_POST['indexPage'] : $Config->indexPage;
			
			if(System::saveConfig($Config)){
				echo '<div class="msg">Настройки успешно сохранены</div>';
				System::notification('Изменена конфигурация системы', 'g');
			}else{
				echo'<div class="msg">Ошибка при сохранении настроек</div>';
				System::notification('Ошибка при сохранении конфигурации системы', 'r');
			}
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'setting.php?\';', 3000);
</script>
<?php
	}
	
	if($act=='addpass'){
		if (!is_string($_POST['current_password'] ?? null) || !password_verify($_POST['current_password'],(string)$Config->adminPassword)) {
            echo '<div class="msg">Текущий пароль не подтвержден.</div>';
        } elseif (!is_string($_POST['new_cfg_password'] ?? null) || $_POST['new_cfg_password']===''){
			echo'<div class="msg">Не все поля заполнены</div>';
		}else{
			$Config->adminPassword = password_hash($_POST['new_cfg_password'], PASSWORD_DEFAULT);
			System::notification('Изменен пароль от панели управления IP '.IP.'', 'g');
			
			if(System::saveConfig($Config)){
				sps_admin_login($Config);
				echo '<div class="msg">Пароль успешно изменен</div>';
			}else{
				echo'<div class="msg">Ошибка при сохранении настроек</div>';
			}
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'setting.php?act=pass\';', 3000);
</script>
<?php
	}
	
	
	
	
	
	
}else{
echo'<div class="msg">Необходимо выполнить авторизацию</div>';
?>
<script type="text/javascript">
setTimeout('window.location.href = \'index.php?\';', 3000);
</script>
<?php
}

require(DR.'/templates/admin/end.php');
?>