<?php
include('../../system/global.dat');

$info = Module::info('file_manager');
$file_size = $info['file_size'];
$size = $file_size*1000000;

$act = $_POST['act'];
if($act == 'files'){
$path = '../../files/';
}else{
$path = '../../files/'.$act.'/';	
}
$sum = 0;

if($_FILES){
	foreach ($_FILES as $key => $value) {
	$sum = $sum + $value['size'];
	
	if($sum > $size){
		echo'<div class="notice-error"><strong>Загрузка невозможна, объем загружаемых файлов больше '.$file_size.'Мб!</strong></div>';
		exit();
		}	
    }
	
	foreach ($_FILES as $key => $value) {	
    move_uploaded_file( $value['tmp_name'], $path.$value['name']);
    }
	
	echo'<div class="notice"><strong>Загрузка прошла успешно!</strong></div>';
}else{
echo'<div class="notice-error"><strong>При загрузке произошла ошибка!</strong></div>';	
}
?>