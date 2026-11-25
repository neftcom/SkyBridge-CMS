<?php
require('../system/global.dat');
require(DR.'/templates/admin/start.php');
if($status=='admin'){
	if($act=='index'){?>
		<div class="header">
			<h1>Уведомления системы</h1>
		</div>
		<div class="menu_page"><a href="index.php">&#8592; Вернуться назад</a></div>
		<div class="content">
		
		
		<div class="slog" id="scroll" style="">
		<?php
			$file = file('../data/logs/notifications.dat');
			foreach($file as $key => $value){
				$arr = explode('|',trim($value),3);
                if (count($arr)!==3) continue;
                $color=preg_match('/^#[0-9a-f]{6}$/iD',$arr[0]) ? $arr[0] : '#333333';
                echo '<div style="color: '.$color.'">'.htmlspecialchars($arr[1],ENT_QUOTES,'UTF-8').' - '.htmlspecialchars(html_entity_decode($arr[2],ENT_QUOTES,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</div>';
			}
		?>
		</div>
		<script type="text/javascript">
			window.onload = function(){
				document.getElementById('scroll').scrollTop = document.getElementById('scroll').scrollHeight;
			}
		</script>
		<?=sps_admin_button('notifications.php',['act'=>'clear'],'Очистить уведомления',true)?> 
		</div>
		
		<?php
		
	}
	if($act=='clear'){
        sps_admin_post();
		filefputs('../data/logs/notifications.dat', '', 'w+');
		System::notification('Выполнена полная очистка уведомлений', 'y');
		echo'<div class="msg">Уведомления успешно очищены</div>';
		?>
		<script type="text/javascript">
			setTimeout('window.location.href = \'notifications.php?\';', 3000);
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