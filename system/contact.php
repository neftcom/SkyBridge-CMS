<?php
// Called by both public forms after the CMS is initialized.
header('Content-Type: application/json; charset=UTF-8');
function contact_reply($code) { echo json_encode(['ok'=>$code]); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); contact_reply('M'); }
$field = static function ($name) { $v = $_POST[$name] ?? ''; return is_string($v) ? trim($v) : ''; };
$name=$field('your_name'); $email=$field('your_email'); $phone=$field('your_number'); $comment=$field('your_comment');
if ($name==='') contact_reply('B');
if (!preg_match("/^[\\pL\\pM0-9 _'.-]{1,120}$/uD", $name)) contact_reply('C');
if ($email==='') contact_reply('H');
if (strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL)) contact_reply('K');
if ($phone==='') contact_reply('D');
if (!preg_match('/^[(+)0-9 -]{4,40}$/D',$phone)) contact_reply('F');
if ($comment==='' || strlen($comment)>32000) contact_reply('G');
$dir=DR.'/data/storage/contact-pending';
if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) contact_reply('M');
require_once __DIR__.'/contact-limit.php';
if (!sps_contact_allowed($dir,IP,time())) contact_reply('R');
$file=$dir.'/'.bin2hex(random_bytes(16)).'.dat';
$body="Имя: $name\nОбратный email: $email\nКонтактный телефон: $phone\n\n$comment";
if (file_put_contents($file,$body,LOCK_EX) === false) contact_reply('M');
$sent = false;
try {
    if (filter_var($Config->emailAddress, FILTER_VALIDATE_EMAIL))
        $sent = mail($Config->emailAddress, 'Сообщение с сайта', $body, [
            'Content-Type'=>'text/plain; charset=UTF-8','Reply-To'=>$email,'From'=>$Config->emailAddress]);
} catch (Throwable $error) { error_log('Contact mail transport failed'); }
if ($sent) { unlink($file); contact_reply('A'); }
contact_reply('S');
