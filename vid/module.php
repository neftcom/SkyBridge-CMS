<?php
require('../system/global.dat');
require('./include/start.dat');

if($status=='admin'){
	
	if(isset($_GET['module'])){$MODULE = $_GET['module'];}
	elseif(isset($_POST['module'])){$MODULE = $_POST['module'];}
	
	if(is_string($MODULE ?? null) && System::validPath($MODULE) && Module::isAdminPage($MODULE)){
		require_once DR.'/system/admin-content.php';
        $selectedRow=sps_admin_content_write($MODULE,$act);
        require Module::pathRun($MODULE, 'admin');	
	}else{
		?>
<div class="msg">Произошла ошибка в запросе</div>
<script type="text/javascript">
setTimeout('window.location.href = \'index.php?\';', 3000);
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

require('include/end.dat');
?>