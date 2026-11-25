<?php
require('../system/global.dat');
require(DR.'/templates/admin/start.php');
require_once __DIR__.'/include/page-visibility.php';
function sps_page_delete_link($id) {
    $page=htmlspecialchars((string)$id, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
    $token=htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8');
    return '<form method="post" action="pages.php" style="display:inline" onsubmit="return confirm(this.dataset.confirm)" data-confirm="Удалить страницу '.$page.'?">'
        .'<input type="hidden" name="act" value="dell"><input type="hidden" name="page" value="'.$page.'">'
        .'<input type="hidden" name="csrf" value="'.$token.'"><button type="submit">Удалить</button></form>';
}
if($status=='admin'){
    if ($act==='visibility') sps_page_update_visibility();
	if($act=='index'){

		echo'<div class="header">
			<h1>Управление страницами</h1>
			
		</div>
		<div class="menu_page">
		<a class="link" href="editor.php?new_page=on">Создать новую страницу</a>
		<a class="link" href="editor.php?page='.$Config->indexPage.'">Редактировать главную страницу</a>';
		if(isset($_COOKIE['lastEditPage'])){
			echo'<a class="link" href="editor.php?page='.htmlspecialchars($_COOKIE['lastEditPage']).'">Редактировать последнюю измененную страницу</a>';
		}
		echo '</div>';
        sps_page_visibility_panel();
        echo '<div class="content">
		<div class="row">
		<form action="pages.php" method="get"><input type="hidden" name="act" value="search">
		<input style="width: 250px;" type="text" name="q" value="" placeholder="Поиск по страницам">
		<input type="submit" name="" value="Поиск"> 
		</form>
		</div>
		<h3>Список всех страниц</h3>
		<div class="listrez">
		';

		// <h3>Страницы</h3>
		// <div class="listrez">
		// <table class="tables tables-pages">
		// <tr>
		// 	<td class="tables_head" colspan="2">Название страниц</td>
		// 	<td class="tables_head">URL</td>
		// 	<td class="tables_head">Доступность</td>
		// 	<td class="tables_head" style="text-align: center;">Дата изменения</td>
		// 	<td class="tables_head" style="text-align: right;">&nbsp;</td>
		// </tr>
		$pages = System::listPages();
		$pages = array_reverse($pages);//перевернули масив
		$nom = count($pages);
		
		//определили количество страниц
		$navigation = 50;
		$kol_page = ceil($nom / $navigation); 
		
		//проверка правильности переменной с номером страницы
		if(isset($_GET['nom_page'])){$nom_page = $_GET['nom_page'];}else{ $nom_page = 1; }
		if(!is_numeric($nom_page) || $nom_page <= 0 || $nom_page > $kol_page){ $nom_page = 1; }
		
		//начало навигации
		$i = ($nom_page - 1) * $navigation;
		$var = $i + $navigation;
		
		while($i < $var){
			if($i < $nom){
				if(Page::exists($pages[$i])){
					$Page = new Page($pages[$i], $Config);
					if (!$Page->published) {
                        $tmp_34 = 'Скрыта на сайте';
                    }elseif($Page->show == 1){
						$tmp_34 = '<span class="g">Доступно всем</span>';
					}elseif($Page->show == 2){
						$tmp_34 = '<span class="r">Доступно пользователям с преференциями</span>';
					}elseif($Page->show == 0){
						$tmp_34 = '<span class="r">Доступно только администратору</span>';
					}else{
						$tmp_34 = '<span class="r">Error</span>';
					}

					$tmp_url = $pages[$i]!=$Config->indexPage?$pages[$i]:'';
					
					echo'<div class="item item_page">
					<div class="right_menu">
					<a href="editor.php?page='.$pages[$i].'&amp;dub=1">Создать дубликат</a>
					<a href="editor.php?page='.$pages[$i].'">Редактировать</a>
                    '.sps_page_visibility_button($Page).'
                    '.sps_page_delete_link($pages[$i]).'
					</div>
					<div class="name_page"><img src="/templates/admin/assets/page.svg" alt=""> <a href="editor.php?page='.$pages[$i].'">'.$Page->name.'</a></div>
					<div>URL: <a href="//'.SERVER.'/'.$tmp_url.'" target="_blank">'.SERVER.'/'.$tmp_url.'</a> ('.$tmp_34.')</div>
					<div>Дата редактирования: '.date("d.m.Y H:i:s", $Page->time).'</div>
					</div>';
				}else{
					echo'<div class="item item_page">
					<div style="color: red;">Error: индекс не связан ни с одной страницей</div>
					<div>Index: '.$pages[$i].'</div>
					<div class="right_menu">
                    '.sps_page_visibility_button($Page).'
                    '.sps_page_delete_link($pages[$i]).'
					</div>
					</div>';
				}
			}
			++$i;
		}
		echo'</div>';
		
		//навигация по номерам страниц
		if($kol_page > 1){//Если количество страниц больше 1, то показываем навигацию
			echo'<div style="margin-top: 25px; text-align: center;">';
			echo'Страницы: ';
			
			for($i = 1; $i <= $kol_page; ++$i){
				if($nom_page == $i){
					echo'<b>('.$i.')</b> ';
				}else{
					echo'<a href="?nom_page='.$i.'">'.$i.'</a> ';
				}
			}
			echo'</div>';
		}
		//конец навигации
		echo'</div>';
	}
	

	if($act=='search'){
        $query=$_GET['q'] ?? $_POST['q'] ?? '';
        $q=is_string($query)?htmlspecialchars(trim($query),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'):'';
        $pattern='#'.preg_quote($q,'#').'#iu';

			echo'<div class="header">
				<h1>Поиск по страницам</h1>
			</div>
			<div class="menu_page"><a href="pages.php">&#8592; Вернуться назад</a></div>
			
			<div class="content">
				<div class="row">
				<form name="form_name" action="pages.php" method="get"><input type="hidden" name="act" value="search">
				<input type="text"style="width: 250px;" name="q" value="'.$q.'" placeholder="Введите запрос" autofocus>
				<input type="submit" name="" value="Поиск">
				</form>
				</div>
				<h3>Результаты поиска:</h3>
				';
				
				if($q != ''){
					
					$pages = System::listPages();
					$pages = array_reverse($pages);//перевернули масив
					
					$pSearchName = array(); // Пустой массив результатов
					$pSearchTitle = array(); // Пустой массив результатов
					$pSearchKeywords = array(); // Пустой массив результатов
					$pSearchDescription = array(); // Пустой массив результатов
					$pSearchID = array(); // Пустой массив результатов
					
					foreach($pages as $value){
						if(Page::exists($value)){
							$Page = new Page($value);
							if(preg_match($pattern,$Page->name)){
								$pSearchName[] = array('name' => $Page->name, 'time' => $Page->time, 'show' => $Page->show, 'id' => $value);
							}elseif(preg_match($pattern,$Page->title)){
								$pSearchTitle[] = array('name' => $Page->name, 'time' => $Page->time, 'show' => $Page->show, 'id' => $value);
							}elseif(preg_match($pattern,$Page->keywords)){
								$pSearchKeywords[] = array('name' => $Page->name, 'time' => $Page->time, 'show' => $Page->show, 'id' => $value);
							}elseif(preg_match($pattern,$Page->description)){
								$pSearchDescription[] = array('name' => $Page->name, 'time' => $Page->time, 'show' => $Page->show, 'id' => $value);
							}elseif(preg_match($pattern,$value)){
								$pSearchID[] = array('name' => $Page->name, 'time' => $Page->time, 'show' => $Page->show, 'id' => $value);
							}

						}
					}

					
					$pSearchResult = array_merge($pSearchName, $pSearchTitle, $pSearchKeywords, $pSearchDescription, $pSearchID);
					echo'<div class="listrez">';
					$i = 0; // Счетчик показов
					foreach($pSearchResult as $value){
						//var_dump($key );

						if($value['show'] == 1){
							$tmp_34 = '<span class="g">Доступно всем</span>';
						}elseif($value['show'] == 2){
							$tmp_34 = '<span class="r">Доступно пользователям с преференциями</span>';
						}elseif($value['show'] == 0){
							$tmp_34 = '<span class="r">Доступно только администратору</span>';
						}else{
							$tmp_34 = '<span class="r">Error</span>';
						}

						$tmp_url = $value['id']!=$Config->indexPage?$value['id']:'';

						
						echo'<div class="item item_page">
						<div class="right_menu">
						<a href="editor.php?page='.$value['id'].'&amp;dub=1">Создать дубликат</a>
						<a href="editor.php?page='.$value['id'].'">Редактировать</a>
                    '.sps_page_delete_link($value['id']).'
						</div>
						<div class="name_page"><img src="/templates/admin/assets/page.svg" alt=""> <a href="editor.php?page='.$value['id'].'">'.preg_replace($pattern,'<mark>$0</mark>',$value['name']).'</a></div>
						<div>URL: <a href="//'.SERVER.'/'.$tmp_url.'" target="_blank">'.SERVER.'/'.$tmp_url.'</a> ('.$tmp_34.')</div>
						<div>Дата редактирования: '.date("d.m.Y H:i:s", $value['time']).'</div>
						</div>';
						
						++$i; if($i == 100) break; // Ограничение показов
					}
					if($i == 0){
						echo'<div class="item item_page">
						<div>Ничего не найдено</div>
						</div>';
					}
					echo'</div>';
					
				}else{echo'<div class="msg">Ошибка в запросе</div>';}
			
			echo'</div>';
	}

	if($act=='dell'){
        sps_admin_post();
        require_once DR.'/modules/site-editor/history.php';
        $pageLock=sps_history_lock(sps_data_root().'/pages');
        $page = $_POST['page'] ?? '';
        if(is_string($page) && System::validPath($page) && $page !== $Config->indexPage && Page::delete($page)){
			System::notification('Удалена страница с идентификатором '.$page.'', 'g');
			echo'<div class="msg">Страница успешно удалена</div>';
		}else{
			System::notification('Ошибка при удалении страницы с идентификатором '.$page.', страница не найдена или запрос некорректен', 'r');
			echo'<div class="msg">Ошибка при удалении страницы</div>';
		}
?>
<script type="text/javascript">
setTimeout('window.location.href = \'pages.php?\';', 3000);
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