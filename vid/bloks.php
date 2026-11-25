<?php
$ACTIVMENU = 'bloks';
require('../system/global.dat');
require(DR.'/templates/admin/start.php');

function sps_menu_row_button($act,$position,$group,$row,$label) {
    $link=str_contains($act,'link');
    $fields=['act'=>$act,($link?'str_link':'str_blok')=>$position,($link?'link_file':'l_o_r')=>$group,
        'revision'=>hash('sha256',rtrim($row,"\r\n"))];
    return sps_admin_button('bloks.php',$fields,$label,str_starts_with($act,'dell'));
}
if($status=='admin'){
    $writeMenu=in_array($act,['dell_link','dell_blok','up_link','down_link','go_to_blok','up_blok','down_blok','new_blok2','editor_blok2','new_link2','editor_link2'],true);
    if ($writeMenu) sps_admin_post();
    $params=$writeMenu ? $_POST : $_GET;
    if ((isset($params['link_file']) && !System::validPath($params['link_file']))
        || (isset($params['l_o_r']) && !in_array($params['l_o_r'],['left','right'],true))) {
        http_response_code(400);exit('Некорректное меню.');
    }
    if ($writeMenu) {
        $menuLock=fopen(sps_data_root().'/navigation/write.lock','c');
        if (!$menuLock || !flock($menuLock,LOCK_EX)) {http_response_code(503);exit('Меню занято.');}
        if (in_array($act,['dell_link','dell_blok','up_link','down_link','go_to_blok','up_blok','down_blok','editor_blok2','editor_link2'],true)) {
            $link=str_contains($act,'link');
            $side=$params['l_o_r'] ?? '';
            if ($act==='go_to_blok') $side=$side==='left'?'right':'left';
            $name=$link ? 'links_'.($params['link_file'] ?? '') : $side.'_bloks';
            $position=filter_var($params[$link?'str_link':'str_blok'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            $rows=@file(sps_data_root().'/navigation/'.$name.'.dat',FILE_IGNORE_NEW_LINES);
            if ($position===false || !isset($rows[$position]) || !is_string($params['revision'] ?? null)
                || !hash_equals(hash('sha256',$rows[$position]),$params['revision'])) {http_response_code(409);exit('Меню изменилось. Обновите страницу.');}
        }
    }
	if($act=='index'){
		$info = Module::info($Config->template);
		
		
?>

<?php
		echo'<div class="header">
			<h1>Управление меню</h1>
		</div>
		
		<div class="content">';
		if($info['gorizont_menu'] == 0 && $info['left_menu'] == 0 && $info['right_menu'] == 0) 
			echo'<div class="msg">Шаблоном не предусмотрено редактировать меню</div>';
		
		
		
		if($info['gorizont_menu']){
			echo'<table class="tables">
			<tr>
				
				<td class="tables_head" colspan="2">Главное меню</td>
				<td class="tables_head" style="text-align: right;"><a href="bloks.php?act=new_link&link_file=gorizont" class="button addlink" title="Добавить ссылку">Добавить</a></td>
			</tr>';
			if(file_exists('../data/navigation/links_gorizont.dat')){
				$link_data = file('../data/navigation/links_gorizont.dat');
				$nom = count($link_data);
				if($nom == 0){
					echo'<tr><td class="img"><img src="/templates/admin/assets/link.svg" alt=""></td><td>Ссылки еще не созданы</td><td>---</td></tr>';
				}
				for($q = 0; $q < $nom; ++$q){
					$link_cfg = explode('<||>',$link_data[$q]);
					if($link_cfg[0] == 'page'){//если ссылка имеет тип На страницу движка
						echo'<tr><td class="img"><img src="/templates/admin/assets/link.svg" alt=""></td><td>'.$link_cfg[2].'</td><td style="text-align: right;">'.sps_menu_row_button('up_link',$q,'gorizont',$link_data[$q],'Вверх').' &nbsp; '.sps_menu_row_button('down_link',$q,'gorizont',$link_data[$q],'Вниз').' &nbsp; <a href="bloks.php?act=editor_link&amp;link_file=gorizont&amp;str_link='.$q.'&amp;rkt=gorizont" title="Редактировать ссылку">Редактировать</a> &nbsp; '.sps_menu_row_button('dell_link',$q,'gorizont',$link_data[$q],'Удалить').'</td></tr>';
					}elseif($link_cfg[0] == 'http'){//если ссылка имеет тип Простая http ссылка
						echo'<tr>
						<td class="img"><img src="/templates/admin/assets/link.svg" alt=""></td><td>'.$link_cfg[2].'</td><td style="text-align: right;">'.sps_menu_row_button('up_link',$q,'gorizont',$link_data[$q],'Вверх').' &nbsp; '.sps_menu_row_button('down_link',$q,'gorizont',$link_data[$q],'Вниз').' &nbsp; <a href="bloks.php?act=editor_link&amp;link_file=gorizont&amp;str_link='.$q.'&amp;rkt=gorizont" title="Редактировать ссылку">Редактировать</a> &nbsp; '.sps_menu_row_button('dell_link',$q,'gorizont',$link_data[$q],'Удалить').'</td></tr>';
					}
				}
			}else{
				echo'<tr><td style="background: url(/templates/admin/assets/link.svg) 50% 50% no-repeat; text-align: center;">&nbsp;</td><td>Ошибка</td><td>---</td></tr>';
			}
			echo'</table>';
		}
		
		
		
		if($info['left_menu']){
			echo'<table class="tables" >
			<tr>
				<td class="tables_head" colspan="2">Левая колонка</td>
				<td class="tables_head"><a href="bloks.php?act=new_blok&amp;l_o_r=left" class="button addlink" title="Добавить новый блок">Добавить</a></td>
			</tr>';
			if(file_exists('../data/navigation/left_bloks.dat')){
				$blok_data = file('../data/navigation/left_bloks.dat');
				$nom = count($blok_data);
				if($nom == 0){
					echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td>Блоки ещё не созданы</td><td style="text-align: right;">---</td></tr>';
				}
				for($i = 0; $i < $nom; ++$i){
					$blok_cfg = explode('<||>',$blok_data[$i]);
					$lin = sps_menu_row_button('up_blok',$i,'left',$blok_data[$i],'Вверх').' &nbsp; 
							'.sps_menu_row_button('down_blok',$i,'left',$blok_data[$i],'Вниз').' &nbsp; 
							'.($info['right_menu']?''.sps_menu_row_button('go_to_blok',$i,'right',$blok_data[$i],'Вправо').' &nbsp; ':'').'
							<a href="bloks.php?act=editor_blok&amp;str_blok='.$i.'&amp;l_o_r=left" title="Редактировать блок">Редактировать</a> &nbsp; 
							'.sps_menu_row_button('dell_blok',$i,'left',$blok_data[$i],'Удалить').'';
					if($blok_cfg[1] == 'links'){//если блок имеет тип Ссылки
						echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td><b>'.$blok_cfg[2].'</b></td><td style="text-align: right;">'.$lin.' &nbsp; <a href="bloks.php?act=new_link&amp;link_file='.$blok_cfg[0].'&amp;rkt=left" class="button addlink" title="Добавить ссылку в этот блок">Добавить</a></td></tr>';
						if(file_exists('../data/navigation/links_'.$blok_cfg[0].'.dat')){
							$link_data = file('../data/navigation/links_'.$blok_cfg[0].'.dat');
							$nom_0067 = count($link_data);
							if($nom_0067 == 0){
								echo'<tr><td class="img">&nbsp;</td><td><img src="/templates/admin/assets/link.svg" alt=""> &nbsp; Ссылки еще не созданы</td><td>---</td></tr>';
							}
							for($q = 0; $q < $nom_0067; ++$q){
								$link_cfg = explode('<||>',$link_data[$q]);
								if($link_cfg[0] == 'page'){//если ссылка имеет тип На страницу движка
									echo'<tr><td class="img">&nbsp;</td><td><img src="/templates/admin/assets/link.svg" alt=""> &nbsp; '.$link_cfg[2].'</td><td style="text-align: right;">'.sps_menu_row_button('up_link',$q,$blok_cfg[0],$link_data[$q],'Вверх').' &nbsp; '.sps_menu_row_button('down_link',$q,$blok_cfg[0],$link_data[$q],'Вниз').' &nbsp; <a href="bloks.php?act=editor_link&amp;link_file='.$blok_cfg[0].'&amp;str_link='.$q.'" title="Редактировать ссылку">Редактировать</a> &nbsp; '.sps_menu_row_button('dell_link',$q,$blok_cfg[0],$link_data[$q],'Удалить').'</td></tr>';
								}elseif($link_cfg[0] == 'http'){//если ссылка имеет тип Простая http ссылка
									echo'<tr><td class="img">&nbsp;</td><td><img src="/templates/admin/assets/link.svg" alt=""> &nbsp; '.$link_cfg[2].'</td><td style="text-align: right;">'.sps_menu_row_button('up_link',$q,$blok_cfg[0],$link_data[$q],'Вверх').' &nbsp; '.sps_menu_row_button('down_link',$q,$blok_cfg[0],$link_data[$q],'Вниз').' &nbsp; <a href="bloks.php?act=editor_link&amp;link_file='.$blok_cfg[0].'&amp;str_link='.$q.'" title="Редактировать ссылку">Редактировать</a> &nbsp; '.sps_menu_row_button('dell_link',$q,$blok_cfg[0],$link_data[$q],'Удалить').'</td></tr>';
								}
							}
						}else{
							echo'<tr><td class="img">&nbsp;</td><td> &nbsp; Ошибка</td><td>---</td></tr>';
						}
					}elseif($blok_cfg[1] == 'html'){//если блок имеет тип HTML
						echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td><b>'.$blok_cfg[2].'</b></td><td style="text-align: right;">'.$lin.'</td></tr>';
					}elseif($blok_cfg[1] == 'module'){//если блок имеет тип Модуль
						echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td><b>'.$blok_cfg[2].'</b></td><td style="text-align: right;">'.$lin.'</td></tr>';
					}else{
						echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td style="color: red;">Ошибка</td><td style="text-align: right;">'.sps_menu_row_button('dell_blok',$i,'left',$blok_data[$i],'Удалить').'</td></tr>';
					}
				}
			}else{
				echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td style="color: red;">Ошибка</td><td style="text-align: right;">---</td></tr>';
			}
			echo'</table>';
		}
		
		if($info['right_menu']){
			echo'<table class="tables" >
			<tr>
				<td class="tables_head"  colspan="2">Правая колонка</td>
				<td class="tables_head"><a href="bloks.php?act=new_blok&amp;l_o_r=right" class="button addlink" title="Добавить новый блок">Добавить</a></td>
			</tr>';
			if(file_exists('../data/navigation/right_bloks.dat')){
				$blok_data = file('../data/navigation/right_bloks.dat');
				$nom = count($blok_data);
				if($nom == 0){
					echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td>Блоки ещё не созданы</td><td style="text-align: right;">---</td></tr>';
				}
				for($i = 0; $i < $nom; ++$i){
					$blok_cfg = explode('<||>',$blok_data[$i]);
					$lin = sps_menu_row_button('up_blok',$i,'right',$blok_data[$i],'Вверх').' &nbsp; 
							'.sps_menu_row_button('down_blok',$i,'right',$blok_data[$i],'Вниз').' &nbsp; 
							'.($info['left_menu']?''.sps_menu_row_button('go_to_blok',$i,'left',$blok_data[$i],'Влево').' &nbsp; ':'').'
							<a href="bloks.php?act=editor_blok&amp;str_blok='.$i.'&amp;l_o_r=right" title="Редактировать блок">Редактировать</a> &nbsp; 
							'.sps_menu_row_button('dell_blok',$i,'right',$blok_data[$i],'Удалить').'';
					if($blok_cfg[1] == 'links'){//если блок имеет тип Ссылки
						echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td><b>'.$blok_cfg[2].'</b></td><td style="text-align: right;">'.$lin.' &nbsp; <a href="bloks.php?act=new_link&amp;link_file='.$blok_cfg[0].'&amp;rkt=right" class="button addlink" title="Добавить ссылку в этот блок">Добавить</a></td></tr>';
						if(file_exists('../data/navigation/links_'.$blok_cfg[0].'.dat')){
							$link_data = file('../data/navigation/links_'.$blok_cfg[0].'.dat');
							$nom_0067 = count($link_data);
							if($nom_0067 == 0){
								echo'<tr><td  class="img">&nbsp;</td><td ><img src="/templates/admin/assets/link.svg" alt=""> &nbsp; Ссылки еще не созданы</td><td style="text-align: right;">---</td></tr>';
							}
							for($q = 0; $q < $nom_0067; ++$q){
								$link_cfg = explode('<||>',$link_data[$q]);
								if($link_cfg[0] == 'page'){//если ссылка имеет тип На страницу движка
									echo'<tr><td class="img">&nbsp;</td><td ><img src="/templates/admin/assets/link.svg" alt=""> &nbsp; '.$link_cfg[2].'</td><td style="text-align: right;">'.sps_menu_row_button('up_link',$q,$blok_cfg[0],$link_data[$q],'Вверх').' &nbsp; '.sps_menu_row_button('down_link',$q,$blok_cfg[0],$link_data[$q],'Вниз').' &nbsp; <a href="bloks.php?act=editor_link&amp;link_file='.$blok_cfg[0].'&amp;str_link='.$q.'" title="Редактировать ссылку">Редактировать</a> &nbsp; '.sps_menu_row_button('dell_link',$q,$blok_cfg[0],$link_data[$q],'Удалить').'</td></tr>';
								}elseif($link_cfg[0] == 'http'){//если ссылка имеет тип Простая http ссылка
									echo'<tr><td class="img">&nbsp;</td><td ><img src="/templates/admin/assets/link.svg" alt=""> &nbsp; '.$link_cfg[2].'</td><td style="text-align: right;">'.sps_menu_row_button('up_link',$q,$blok_cfg[0],$link_data[$q],'Вверх').' &nbsp; '.sps_menu_row_button('down_link',$q,$blok_cfg[0],$link_data[$q],'Вниз').' &nbsp; <a href="bloks.php?act=editor_link&amp;link_file='.$blok_cfg[0].'&amp;str_link='.$q.'" title="Редактировать ссылку">Редактировать</a> &nbsp; '.sps_menu_row_button('dell_link',$q,$blok_cfg[0],$link_data[$q],'Удалить').'</td></tr>';
								}
							}
						}else{
							echo'<tr><td class="img">&nbsp;</td><td ><img src="/templates/admin/assets/link.svg" alt=""> &nbsp; Ошибка</td><td style="text-align: right;">---</td></tr>';
						}
					}elseif($blok_cfg[1] == 'html'){//если блок имеет тип HTML
						echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td><b>'.$blok_cfg[2].'</b></td><td style="text-align: right;">'.$lin.'</td></tr>';
					}elseif($blok_cfg[1] == 'module'){//если блок имеет тип Модуль
						echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td><b>'.$blok_cfg[2].'</b></td><td style="text-align: right;">'.$lin.'</td></tr>';
					}else{
						echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td style="color: red;">Ошибка</td><td style="text-align: right;">'.sps_menu_row_button('dell_blok',$i,'right',$blok_data[$i],'Удалить').'</td></tr>';
					}
				}
			}else{
				echo'<tr><td class="img"><img src="/templates/admin/assets/blok.svg" alt=""></td><td style="color: red;">Ошибка</td><td style="text-align: right;">---</td></tr>';
			}
			echo'</table>';
		}
		echo'</div>';
	}
	
	if($act=='new_blok2'){
		$name_blok = htmlspecialchars(specfilter($_POST['name_blok']));
		$type_blok = htmlspecialchars(specfilter($_POST['type_blok']));
		$l_o_r = htmlspecialchars(specfilter($_POST['l_o_r']));
		$editor = $_POST['editor'];
		
		if($name_blok != '' && $type_blok != '' && ($l_o_r == 'left' || $l_o_r == 'right')){
			if($type_blok == 'links'){
				$new_id = time();
				$kod=''.$new_id.'<||>links<||>'.$name_blok.'<||>';
				filefputs('../data/navigation/'.$l_o_r.'_bloks.dat', $kod."\n", 'a+');
				filefputs('../data/navigation/links_'.$new_id.'.dat', '', 'w+');
			}elseif($type_blok == 'html'){
				//if(get_magic_quotes_gpc()){$editor = stripslashes ($editor);}//Удаляем слеши сами если magic_quotes включены
				$new_id = time();
				$kod=''.$new_id.'<||>html<||>'.$name_blok.'<||>';
				filefputs('../data/navigation/'.$l_o_r.'_bloks.dat', $kod."\n", 'a+');
				filefputs('../data/navigation/html_'.$new_id.'.dat', $editor, 'w+');
			}else{
				$kod=''.$type_blok.'<||>module<||>'.$name_blok.'<||>';
				filefputs('../data/navigation/'.$l_o_r.'_bloks.dat', $kod."\n", 'a+');
			}
			echo'<div class="msg">Блок успешно добавлен</div>';
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 3000);
</script>
<?php
	}
	
	if($act=='new_blok'){
		echo'
		<div class="header">
			<h1>Добавление нового блока</h1>
		</div>
		<div class="menu_page"><a href="bloks.php">&#8592; Вернуться назад</a></div>
		<div class="content">
		<form name="forma" action="bloks.php?" method="post">
		<INPUT TYPE="hidden" NAME="act" VALUE="new_blok2">'.sps_admin_csrf_input().'
		<INPUT TYPE="hidden" NAME="l_o_r" VALUE="'.htmlspecialchars($_GET['l_o_r']).'">
		
		<table class="tblform">
		<tr>
			<td>Название блока:</td>
			<td><input type="text" name="name_blok" value="" size="25"></td>
		</tr>
		<tr>
			<td>Тип блока:</td>
			<td>
				<SELECT NAME="type_blok" onChange="document.getElementById(\'ed\').style.display = (document.getElementById(\'sel\').selected)?\'\':\'none\';">
				<OPTION VALUE="links" selected>Блок из ссылок на страницы сайта
				<OPTION VALUE="html" id="sel">Блок html кода';
				$listModules = System::listModules();
				foreach($listModules as $value){
					if(Module::isIntegrationBlok($value)){
						$info = Module::info($value);
						echo '<OPTION VALUE="'.$value.'">Модуль "'.$info['name'].' '.$info['version'].'"';
					}
				}
				echo'</SELECT>
			</td>
		</tr>
		<tr id="ed" style="display: none;">
			<td>&nbsp;</td>
			<td>
				<TEXTAREA id="editor" NAME="editor" ROWS="20" COLS="100" class="editor">'.htmlspecialchars('<p>Содержимое блока</p>').'</TEXTAREA>
			</td>
		</tr>
		<tr>
			<td>&nbsp;</td>
			<td><input type="submit" name="" value="Добавить блок"> &nbsp; <a href="bloks.php?">Вернуться назад</a></td>
		</tr>
		</table>
		
		</form>
		</div>';
	}
	
	if($act=='dell_blok'){
		$str_blok = htmlspecialchars(specfilter($_POST['str_blok']));
		$l_o_r = htmlspecialchars(specfilter($_POST['l_o_r']));
		
		if(is_numeric($str_blok) && ($l_o_r == 'left' || $l_o_r == 'right')){
			$bloks_list = file('../data/navigation/'.$l_o_r.'_bloks.dat');
			$cfg_blok = explode('<||>',$bloks_list[$str_blok]);
			if($cfg_blok[1] == 'links'){ unlink('../data/navigation/links_'.$cfg_blok[0].'.dat'); }
			if($cfg_blok[1] == 'html'){ unlink('../data/navigation/html_'.$cfg_blok[0].'.dat'); }
			//Удаляем из списка
			$nom = count($bloks_list);
			$f = fopen('../data/navigation/'.$l_o_r.'_bloks.dat', 'w+');
			for($i = 0; $i < $nom; ++$i){
				if($str_blok != $i){
					fputs($f,$bloks_list[$i]);
				}
			}
			fclose($f);
			echo'<div class="msg">Блок успешно удален</div>';
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 3000);
</script>
<?php
	}
	
	
	if($act=='editor_blok'){
		$str_blok = htmlspecialchars(specfilter($_GET['str_blok']));
		$l_o_r = htmlspecialchars(specfilter($_GET['l_o_r']));
		
		if(is_numeric($str_blok) && ($l_o_r == 'left' || $l_o_r == 'right')){
			$bloks_list = file('../data/navigation/'.$l_o_r.'_bloks.dat');
			$cfg_blok = explode('<||>',$bloks_list[$str_blok]);
			echo'<div class="header"><h1>Редактирование блока</h1></div>
			<div class="menu_page"><a href="bloks.php">&#8592; Вернуться назад</a></div>
			<div class="content">
			
			<form name="forma" action="bloks.php?" method="post">
			<INPUT TYPE="hidden" NAME="act" VALUE="editor_blok2">'.sps_admin_csrf_input().'<input type="hidden" name="revision" value="'.hash('sha256',rtrim($bloks_list[$str_blok],"\r\n")).'">
			<INPUT TYPE="hidden" NAME="str_blok" VALUE="'.$str_blok.'">
			<INPUT TYPE="hidden" NAME="l_o_r" VALUE="'.$l_o_r.'">
			
			<table class="tblform">
			<tr>
				<td>Название блока:</td>
				<td><input type="text" name="name_blok" value="'.$cfg_blok[2].'" size="25"></td>
			</tr>
			<tr>
				<td>Тип блока:</td>
				<td>';
			echo'<SELECT NAME="type_blok" onChange="document.getElementById(\'ed\').style.display = (document.getElementById(\'sel\').selected)?\'\':\'none\';">';
			if($cfg_blok[1] == 'links'){
				echo'<OPTION VALUE="links" selected>Блок из ссылок на страницы сайта';
				echo'<OPTION VALUE="html" id="sel">Блок html кода';
			}elseif($cfg_blok[1] == 'html'){
				echo'<OPTION VALUE="links">Блок из ссылок на страницы сайта';
				echo'<OPTION VALUE="html" id="sel" selected>Блок html кода';
			}elseif($cfg_blok[1] == 'module'){
				echo'<OPTION VALUE="links">Блок из ссылок на страницы сайта';
				echo'<OPTION VALUE="html" id="sel">Блок html кода';
				if(!Module::exists($cfg_blok[0])){
					echo'<OPTION VALUE="'.$cfg_blok[0].'" selected> - Подключенный модуль не найден';
				}
			}
			
			
			$listModules = System::listModules();
			foreach($listModules as $value){
				if(Module::isIntegrationBlok($value)){
					$info = Module::info($value);
					echo '<OPTION VALUE="'.$value.'" '.($cfg_blok[0] == $value?'selected':'').'>Модуль "'.$info['name'].' '.$info['version'].'"';
				}
			}
			
			
			
			echo'</SELECT></td>
			</tr>';
			
			if($cfg_blok[1] == 'html'){
				$blok_content = (file_exists('../data/navigation/html_'.$cfg_blok[0].'.dat'))?htmlspecialchars(file_get_contents('../data/navigation/html_'.$cfg_blok[0].'.dat')):'';
			}else{$blok_content = '';}
			echo'<tr id="ed" style="display: none;">
				<td>&nbsp;</td>
				<td><TEXTAREA id="editor" NAME="editor" ROWS="20" COLS="100" class="editor">'.$blok_content.'</TEXTAREA></td>
			</tr>';
?>
<script type="text/javascript">
document.getElementById('ed').style.display = (document.getElementById('sel').selected)?'':'none';
</script>
<?php
			echo'<tr>
				<td>&nbsp;</td>
				<td><input type="submit" name="" value="Сохранить"> &nbsp; <a href="bloks.php?">Вернуться назад</a></td>
			</tr>
			</table>
			</form>
			</div>';
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
	}
      
      
	if($act=='editor_blok2'){
		$str_blok = htmlspecialchars(specfilter($_POST['str_blok']));
		$name_blok = htmlspecialchars(specfilter($_POST['name_blok']));
		$l_o_r = htmlspecialchars(specfilter($_POST['l_o_r']));
        $type_blok = htmlspecialchars(specfilter($_POST['type_blok']));
        $editor = $_POST['editor'];
		//if(get_magic_quotes_gpc()){$editor = stripslashes ($editor);}//Удаляем слеши сами если magic_quotes включены
		
		if($name_blok != '' && $type_blok != '' && ($l_o_r == 'left' || $l_o_r == 'right')){
			$bloks_list = file('../data/navigation/'.$l_o_r.'_bloks.dat');
			$cfg_blok = explode('<||>',$bloks_list[$str_blok]);
			
			//$new_id = ($cfg_blok[1] == 'module')?time():$cfg_blok[0];
			
			if($type_blok == 'links'){
				if(file_exists('../data/navigation/html_'.$cfg_blok[0].'.dat')){ unlink('../data/navigation/html_'.$cfg_blok[0].'.dat');}
				if(file_exists('../data/navigation/links_'.$cfg_blok[0].'.dat')){
					$inset = $cfg_blok[0].'<||>links<||>'.$name_blok.'<||>';
				}else{
					$new_id = time();
					filefputs('../data/navigation/links_'.$new_id.'.dat', '', 'w+');
					$inset = $new_id.'<||>links<||>'.$name_blok.'<||>';
				}
			}elseif($type_blok == 'html'){
				if(file_exists('../data/navigation/links_'.$cfg_blok[0].'.dat')){ unlink('../data/navigation/links_'.$cfg_blok[0].'.dat');}
				if(file_exists('../data/navigation/html_'.$cfg_blok[0].'.dat')){
					filefputs('../data/navigation/html_'.$cfg_blok[0].'.dat', $editor, 'w+');
					$inset = $cfg_blok[0].'<||>html<||>'.$name_blok.'<||>';
				}else{
					$new_id = time();
					filefputs('../data/navigation/html_'.$new_id.'.dat', $editor, 'w+');
					$inset = $new_id.'<||>html<||>'.$name_blok.'<||>';
				}
			}else{
				if(file_exists('../data/navigation/html_'.$cfg_blok[0].'.dat')){ unlink('../data/navigation/html_'.$cfg_blok[0].'.dat');}
				if(file_exists('../data/navigation/links_'.$cfg_blok[0].'.dat')){ unlink('../data/navigation/links_'.$cfg_blok[0].'.dat');}
				$inset = $type_blok.'<||>module<||>'.$name_blok.'<||>';
			}
				
			//Изменяем строку
			$bloks_list[$str_blok] = str_replace($bloks_list[$str_blok],$inset."\n",$bloks_list[$str_blok]);
			
			//перезаписываем файл
			$nom = count($bloks_list);
			$f = fopen('../data/navigation/'.$l_o_r.'_bloks.dat', 'w+');
			for($i = 0; $i < $nom; ++$i){
				fputs($f,$bloks_list[$i]);
			}
			fclose($f);
			
			echo'<div class="msg">Блок успешно изменен</div>';
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 3000);
</script>
<?php
	}
      
	if($act=='go_to_blok'){
		$str_blok = htmlspecialchars(specfilter($_POST['str_blok']));
		$l_o_r = htmlspecialchars(specfilter($_POST['l_o_r']));
		
		if(is_numeric($str_blok) && ($l_o_r == 'left' || $l_o_r == 'right')){
			$from_l_o_r = ($l_o_r == 'right')?'left':'right';
			//Удаляем блок из списка
			$bloks_list = file('../data/navigation/'.$from_l_o_r.'_bloks.dat');
			$nom = count($bloks_list);
			$f = fopen('../data/navigation/'.$from_l_o_r.'_bloks.dat', 'w+');
			for($i = 0; $i < $nom; ++$i){
				if($str_blok != $i){
					fputs($f,$bloks_list[$i]);
				}
			}
			fclose($f);
			//Записываем новый блок в список
			filefputs('../data/navigation/'.$l_o_r.'_bloks.dat', $bloks_list[$str_blok], 'a+');
			echo'<div class="msg">Блок успешно перенесен</div>';
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 3000);
</script>
<?php
	}
	
	if($act=='up_blok'){
		$str_blok = htmlspecialchars(specfilter($_POST['str_blok']));
		$l_o_r = htmlspecialchars(specfilter($_POST['l_o_r']));
		
		if(is_numeric($str_blok) && ($l_o_r == 'left' || $l_o_r == 'right')){
			
			$bloks_list = file('../data/navigation/'.$l_o_r.'_bloks.dat');
			$nom = count($bloks_list);
			
			if($str_blok > 0){
				$up_str_blok = $str_blok - 1;
				
				$tmp_str = $bloks_list[$up_str_blok];//Верхнюю строку сохраняем во временную переменную
				$bloks_list[$up_str_blok] = $bloks_list[$str_blok];//Верхнюю строку заменяем на нижнюю
				$bloks_list[$str_blok] = $tmp_str;//нижнюю заменяем на верхнюю, которая была сохранена
				
				//перезаписываем файл
				$f = fopen('../data/navigation/'.$l_o_r.'_bloks.dat', 'w+');
				for($i = 0; $i < $nom; ++$i){
					fputs($f,$bloks_list[$i]);
				}
				fclose($f);
				echo'<div class="msg">Блок успешно перенесен</div>';
			}else{
				echo'<div class="msg">Ошибка, выше переносить нельзя</div>';
			}
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 2000);
</script>
<?php
	}
	
	
	if($act=='down_blok'){
		$str_blok = htmlspecialchars(specfilter($_POST['str_blok']));
		$l_o_r = htmlspecialchars(specfilter($_POST['l_o_r']));
		
		if(is_numeric($str_blok) && ($l_o_r == 'left' || $l_o_r == 'right')){
			
			$bloks_list = file('../data/navigation/'.$l_o_r.'_bloks.dat');
			$nom = count($bloks_list);
			
			if($str_blok < ($nom - 1)){
				$down_str_blok = $str_blok + 1;
			
				$tmp_str = $bloks_list[$down_str_blok];//Нижнюю строку сохраняем во временную переменную
				$bloks_list[$down_str_blok] = $bloks_list[$str_blok];//Нижнюю строку заменяем на верхнюю
				$bloks_list[$str_blok] = $tmp_str;//верхнюю заменяем на нижнюю которая была сохранена
				
				//перезаписываем файл
				$f = fopen('../data/navigation/'.$l_o_r.'_bloks.dat', 'w+');
				for($i = 0; $i < $nom; ++$i){
					fputs($f,$bloks_list[$i]);
				}
				fclose($f);
				echo'<div class="msg">Блок успешно перенесен</div>';
			}else{
				echo'<div class="msg">Ошибка, ниже переносить нельзя</div>';
			}
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 2000);
</script>
<?php
	}

//////////////////////////////////////////////////--Управление ссылками!--////////////////////////////////////////////////////

     
	if($act=='new_link'){
		$link_file = htmlspecialchars(specfilter($_GET['link_file']));
		if(file_exists('../data/navigation/links_'.$link_file.'.dat')){
?>
<script type="text/javascript">
function sethttp(){
document.getElementById('page').style.display = 'none';
document.getElementById('http').style.display = '';
document.getElementById('type_link').value = 'http';
}
function setpage(){
document.getElementById('page').style.display = '';
document.getElementById('http').style.display = 'none';
document.getElementById('type_link').value = 'page';
}
</script>
<?php
			echo'<div class="header"><h1>Создание новой ссылки</h1></div>
			<div class="menu_page"><a href="bloks.php">&#8592; Вернуться назад</a></div>
			<div class="content">
			
			<form name="forma" action="bloks.php?" method="post">
			<INPUT TYPE="hidden" NAME="act" VALUE="new_link2">'.sps_admin_csrf_input().'
			<INPUT TYPE="hidden" NAME="link_file" VALUE="'.$link_file.'">
			<INPUT TYPE="hidden" NAME="type_link" id="type_link" VALUE="page">
			<table class="tblform">
			<tr>
				<td>Название ссылки:</td>
				<td><input type="text" name="name_link" value="" size="25"></td>
			</tr>
			<tr id="page">
				<td>Ссылка на:</td>
				<td><SELECT NAME="page_link" >';
				$listPages = System::listPages();
				$listPages = array_reverse($listPages);//перевернули массив
				$nom = count($listPages);
				if($nom == 0){echo'<OPTION VALUE="">Страницы ещё не созданы';}
				for($i = 0; $i < $nom; ++$i){
					if(Page::exists($listPages[$i])){
						$Page = new Page($listPages[$i], $Config);
						echo'<OPTION VALUE="'.$listPages[$i].'">'.$Page->name.'';
					}
				}
				echo'</SELECT><br><a href="javascript:void(0);" onclick="sethttp();">Ввести ссылку вручную</a></td>
			</tr>
			<tr id="http" style="display: none;">
				<td>Ссылка на:</td>
				<td><input type="text" name="url_link" value="http://" size="25"><br><a href="javascript:void(0);" onclick="setpage();">Выбрать страницу из списка</a></td>
			</tr>
			<tr>
				<td>&nbsp;</td>
				<td><input type="submit" name="" value="Создать ссылку"> &nbsp; <a href="bloks.php?">Вернуться назад</a></td>
			</tr>
			</table>
			</form>
			</div>';
     }
	else{
			echo'<div class="msg">Запрос неверен</div>';
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 3000);
</script>
<?php
		}
	}
	
	
	if($act=='new_link2'){
		$link_file = htmlspecialchars(specfilter($_POST['link_file']));
		$type_link = htmlspecialchars(specfilter($_POST['type_link']));
		$name_link = htmlspecialchars(specfilter($_POST['name_link']));
		$page_link = htmlspecialchars(specfilter($_POST['page_link']));
		$url_link = htmlspecialchars(specfilter($_POST['url_link']));
        if ($type_link==='http' && Page::menuHttpUrl($url_link)==='') {http_response_code(422);echo '<p role="alert">Укажите безопасную ссылку HTTP, HTTPS или адрес сайта.</p>';require DR.'/templates/admin/end.php';return;}
        if ($type_link==='page' && (!System::validPath($page_link) || !Page::exists($page_link))) {http_response_code(422);echo '<p role="alert">Страница не найдена.</p>';require DR.'/templates/admin/end.php';return;}
		
		if(file_exists('../data/navigation/links_'.$link_file.'.dat')){
			if($type_link == 'page'){
				if(file_exists('../data/pages/cfg_'.$page_link.'.dat') && file_exists('../data/pages/page_'.$page_link.'.dat')){
					$inset = 'page<||>'.$page_link.'<||>'.$name_link.'<||>';
					filefputs('../data/navigation/links_'.$link_file.'.dat', $inset."\n", 'a+');
					echo'<div class="msg">Ссылка успешно создана</div>';
				}else{
					echo'<div class="msg">Ошибка</div>';
				}
			}elseif($type_link == 'http'){
				$inset = 'http<||>'.$url_link.'<||>'.$name_link.'<||>';
				filefputs('../data/navigation/links_'.$link_file.'.dat', $inset."\n", 'a+');
				echo'<div class="msg">Ссылка успешно создана</div>';
			}else{
				echo'<div class="msg">Ошибка</div>';
			}
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 3000);
</script>
<?php
	}
	
	
	if($act=='dell_link'){
		$link_file = htmlspecialchars(specfilter($_POST['link_file']));
		$str_link = htmlspecialchars(specfilter($_POST['str_link']));
		if(file_exists('../data/navigation/links_'.$link_file.'.dat')){
			$links_list = file('../data/navigation/links_'.$link_file.'.dat');
			$nom = count($links_list);
			$f = fopen('../data/navigation/links_'.$link_file.'.dat', 'w+');
			for($i = 0; $i < $nom; ++$i){
				if($str_link != $i){
					fputs($f,$links_list[$i]);
				}
			}
			fclose($f);
			echo'<div class="msg">Ссылка успешно удалена</div>';
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 3000);
</script>
<?php
	}
	
	
	if($act=='editor_link'){
		$link_file = htmlspecialchars(specfilter($_GET['link_file']));
		$str_link = htmlspecialchars(specfilter($_GET['str_link']));
		if(file_exists('../data/navigation/links_'.$link_file.'.dat')){
?>
<script type="text/javascript">
function sethttp(){
document.getElementById('page').style.display = 'none';
document.getElementById('http').style.display = '';
document.getElementById('type_link').value = 'http';
}
function setpage(){
document.getElementById('page').style.display = '';
document.getElementById('http').style.display = 'none';
document.getElementById('type_link').value = 'page';
}
</script>
<?php
			$links_list = file('../data/navigation/links_'.$link_file.'.dat');
			$cfg_link = explode('<||>',$links_list[$str_link]);
			echo'<div class="header"><h1>Редактирование ссылки</h1></div>
			<div class="menu_page"><a href="bloks.php">&#8592; Вернуться назад</a></div>
			<div class="content">
			<form name="forma" action="bloks.php?" method="post">
			<INPUT TYPE="hidden" NAME="act" VALUE="editor_link2">'.sps_admin_csrf_input().'<input type="hidden" name="revision" value="'.hash('sha256',rtrim($links_list[$str_link],"\r\n")).'">
			<INPUT TYPE="hidden" NAME="link_file" VALUE="'.$link_file.'">
			<INPUT TYPE="hidden" NAME="str_link" VALUE="'.$str_link.'">
			<INPUT TYPE="hidden" NAME="type_link" id="type_link" VALUE="'.$cfg_link[0].'">
			<table class="tblform">
			<tr>
				<td>Название ссылки:</td>
				<td><input type="text" name="name_link" value="'.$cfg_link[2].'" size="25"></td>
			</tr>
			<tr id="page">
				<td>Ссылка на:</td>
				<td><SELECT NAME="page_link" >';
				$listPages = System::listPages();
				$listPages = array_reverse($listPages);//перевернули массив
				$nom = count($listPages);
				if($nom == 0){echo'<OPTION VALUE="">Страницы ещё не созданы';}
				for($i = 0; $i < $nom; ++$i){
					if(Page::exists($listPages[$i])){
						$Page = new Page($listPages[$i], $Config);
						if($cfg_link[0] == 'page'){$selected = ($cfg_link[1] == $listPages[$i])?'selected':'';}else{$selected = '';}
						echo'<OPTION VALUE="'.$listPages[$i].'" '.$selected.'>'.$Page->name.'';
					}
				}
				$tmp_url = ($cfg_link[0] == 'page')?'/':'';
				echo'</SELECT><br><a href="javascript:void(0);" onclick="sethttp();">Ввести ссылку вручную</a></td>
			</tr>
			<tr id="http">
				<td>Ссылка на:</td>
				<td><input type="text" name="url_link" value="'.$tmp_url.$cfg_link[1].'" size="25"><br><a href="javascript:void(0);" onclick="setpage();">Выбрать страницу из списка</a></td>
			</tr>
			<tr>
				<td>&nbsp;</td>
				<td><input type="submit" name="" value="Сохранить"> &nbsp; <a href="bloks.php?">Вернуться назад</a></td>
			</tr>
			</table>
			</form>
			</div>';
if($cfg_link[0] == 'page'){
?>
<script type="text/javascript">
document.getElementById('page').style.display = '';
document.getElementById('http').style.display = 'none';
</script>
<?php
}
if($cfg_link[0] == 'http'){
?>
<script type="text/javascript">
document.getElementById('page').style.display = 'none';
document.getElementById('http').style.display = '';
</script>
<?php
}
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
	}

	if($act=="editor_link2"){
		$link_file = htmlspecialchars(specfilter($_POST['link_file']));
		$str_link = htmlspecialchars(specfilter($_POST['str_link']));
		$type_link = htmlspecialchars(specfilter($_POST['type_link']));
		$name_link = htmlspecialchars(specfilter($_POST['name_link']));
		$page_link = htmlspecialchars(specfilter($_POST['page_link']));
		$url_link = htmlspecialchars(specfilter($_POST['url_link']));
        if ($type_link==='http' && Page::menuHttpUrl($url_link)==='') {http_response_code(422);echo '<p role="alert">Укажите безопасную ссылку HTTP, HTTPS или адрес сайта.</p>';require DR.'/templates/admin/end.php';return;}
        if ($type_link==='page' && (!System::validPath($page_link) || !Page::exists($page_link))) {http_response_code(422);echo '<p role="alert">Страница не найдена.</p>';require DR.'/templates/admin/end.php';return;}
		
		if(file_exists('../data/navigation/links_'.$link_file.'.dat')){
			$links_list = file('../data/navigation/links_'.$link_file.'.dat');
			$cfg_link = explode('<||>',$links_list[$str_link]);
			if($type_link == 'page'){
				$inset = 'page<||>'.$page_link.'<||>'.$name_link.'<||>';
			}
			if($type_link == 'http'){
				$inset = 'http<||>'.$url_link.'<||>'.$name_link.'<||>';
			}
			$links_list[$str_link] = str_replace($links_list[$str_link], $inset."\n", $links_list[$str_link]);
			//перезаписываем файл
			$nom = count($links_list);
			$f = fopen('../data/navigation/links_'.$link_file.'.dat', 'w+');
			for($i = 0; $i < $nom; ++$i)
			{
				fputs($f,$links_list[$i]);
			}
			fclose($f);
			echo'<div class="msg">Ссылка успешно изменена</div>';
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 3000);
</script>
<?php
	}



	if($act=='up_link'){
		$link_file = htmlspecialchars(specfilter($_POST['link_file']));
		$str_link = htmlspecialchars(specfilter($_POST['str_link']));
		if(is_numeric($str_link)){
			$links_list = file('../data/navigation/links_'.$link_file.'.dat');
			$nom = count($links_list);
			if($str_link > 0){
				$up_str_link = $str_link - 1;
				$tmp_str = $links_list[$up_str_link];//Верхнюю строку сохраняем в временную переменную
				$links_list[$up_str_link] = $links_list[$str_link];//Верхнюю строку заменяем на нижнюю
				$links_list[$str_link] = $tmp_str;//нижнюю заменяем на верхнюю которая была сохранена
				//перезаписываем файл
				$f = fopen('../data/navigation/links_'.$link_file.'.dat', 'w+');
				for($i = 0; $i < $nom; ++$i){
					fputs($f,$links_list[$i]);
				}
				fclose($f);
				echo'<div class="msg">Ссылка успешно перенесена</div>';
			}else{
				echo'<div class="msg">Ошибка</div>';
			}
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 2000);
</script>
<?php
	}
	
	if($act=='down_link'){
		$link_file = htmlspecialchars(specfilter($_POST['link_file']));
		$str_link = htmlspecialchars(specfilter($_POST['str_link']));
		if(is_numeric($str_link)){
			$links_list = file('../data/navigation/links_'.$link_file.'.dat');
			$nom = count($links_list);
			if($str_link < ($nom - 1)){
				$down_str_link = $str_link + 1;
				$tmp_str = $links_list[$down_str_link];//Нижнюю строку сохраняем во временную переменную
				$links_list[$down_str_link] = $links_list[$str_link];//Нижнюю строку заменяем на верхнюю
				$links_list[$str_link] = $tmp_str;//верхнюю заменяем на нижнюю, которая была сохранена
				//перезаписываем файл
				$f = fopen('../data/navigation/links_'.$link_file.'.dat', 'w+');
				for($i = 0; $i < $nom; ++$i){
					fputs($f,$links_list[$i]);
				}
				fclose($f);
				echo'<div class="msg">Ссылка успешно перенесена</div>';
			}else{
				echo'<div class="msg">Ошибка</div>';
			}
		}else{
			echo'<div class="msg">Ошибка</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'bloks.php?\';', 2000);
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

// Г.код из 2007


require(DR.'/templates/admin/end.php');
?>