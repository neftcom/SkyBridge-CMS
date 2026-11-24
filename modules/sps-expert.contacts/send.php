<?php

require('../../system/global.dat');

if(isset($_POST['your_name'])){$your_name = $_POST['your_name'];}
if(isset($_POST['your_email'])){$your_email = $_POST['your_email'];}
if(isset($_POST['your_number'])){$your_number = htmlspecialchars($_POST['your_number']);}
if(isset($_POST['your_comment'])){$your_comment = $_POST['your_comment'];}

$to = $Config->emailAddress;

$subject1 = 'Сообщение с сайта';
$subject2 = 'СПС-Экспертиза';
$body = "Пользователь $your_name отправил сообщение. \n\n Имя: $your_name \n Обратный email: $your_email \n Контактный телефон: $your_number \n Текст сообщения: \n $your_comment";

if(trim($your_comment)){$error4 = 1;}else{$arResult['ok'] = 'G';$error4 = 0;}

if(filter_var($your_email, FILTER_VALIDATE_EMAIL)){$error2 = 1;}else{
if($your_email == false){$arResult['ok'] = 'H';$error2 = 0;}else{$arResult['ok'] = 'K';$error2 = 0;}
}

if (preg_match('/^[(+)0-9 -]+$/',$your_number)){$error3 = 1;}else{
if($your_number == false){$arResult['ok'] = 'D';$error3 = 0;}else{$arResult['ok'] = 'F';$error3 = 0;}	
}

if (preg_match('/^[аёр-яАЁР-Яa-zA-Z0-9_ -]+$/',$your_name)){$error1 = 1;}else{
if($your_name == false){$arResult['ok'] = 'B';$error1 = 0;}else{$arResult['ok'] = 'C';$error1 = 0;}
}

if($error1 == 1 && $error2 == 1 && $error3 == 1 && $error4 == 1){
	
$headers = "Content-type: text/plain; charset=\"utf-8\"\r\n";
$headers .= "MIME-Version: 1.0\r\n";
$headers .= "From: ".$subject2." <".$to.">\r\n";
$headers .= "Date: ". date('D, d M Y h:i:s O') ."\r\n";
mail($to, $subject1, $body, $headers);
	
$arResult['ok'] = 'A';

}
			
echo json_encode($arResult);		
			
?>