<?php
// Called by both public forms after the CMS is initialized.
require_once __DIR__.'/contact-topics.php';
function contact_reply($code) {
    if (($_POST['browser_form'] ?? '')==='1' && str_contains($_SERVER['HTTP_ACCEPT'] ?? '','text/html')) {
        header('Content-Type: text/html; charset=UTF-8');
        $topic=$_POST['topic'] ?? '';
        $back=is_string($topic) && isset(sps_contact_topics()[$topic])?'/contacts?topic='.rawurlencode($topic):'/contacts';
        echo '<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>Обращение</title><link rel="stylesheet" href="/templates/sps-expert/compact.css"><main class="sps-inner"><h1>'
            .sps_contact_messages()[$code].'</h1><a href="'.$back.'">Вернуться в контакты</a></main></html>';
    } else {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok'=>$code]);
    }
    exit;
}
Module::guardHttp($contactEndpoint,$status,static fn()=>contact_reply('M'));
require_once DR.'/system/media-upload.php';
sps_media_check_request_size();
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>131072) {http_response_code(413);contact_reply('G');}
$field = static function ($name) { $v = $_POST[$name] ?? ''; return is_string($v) ? trim($v) : ''; };
$name=$field('your_name'); $email=$field('your_email'); $phone=$field('your_number'); $comment=$field('your_comment');
if ($name==='') contact_reply('B');
if (!preg_match("/^[\\pL\\pM0-9 _'.-]{1,120}$/uD", $name)) contact_reply('C');
if ($email==='') contact_reply('H');
if (strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL)) contact_reply('K');
if ($phone==='') contact_reply('D');
if (!preg_match('/^[(+)0-9 -]{4,40}$/D',$phone)) contact_reply('F');
if ($comment==='' || strlen($comment)>32000) contact_reply('G');
$dir=sps_data_root().'/modules/contact-inbox';
if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) contact_reply('M');
require_once __DIR__.'/contact-limit.php';
if (!sps_contact_allowed($dir,IP,time())) contact_reply('R');
require_once DR.'/modules/contact-inbox/delivery.php';
$id=bin2hex(random_bytes(16));
$topic=sps_contact_topics()[$field('topic')] ?? '';
$body=($topic!==''?'Тема: '.$topic."\n":'')."Имя: $name\nОбратный email: $email\nКонтактный телефон: $phone\n\n$comment";
if (!preg_match('//u',$body)) contact_reply('G');
try {
    $settings=sps_contact_settings();
    $channel=sps_contact_choose($settings,$_POST['channel'] ?? null);
    if ($channel==='') contact_reply('Q');
    $record=sps_contact_record($body,$email,[$channel=>$settings[$channel]],$Config->emailAddress);
    sps_contact_enqueue($dir,$id,$record);

} catch (Throwable $e) { contact_reply('M'); }
try { $delivered=sps_contact_process($id,$Config->emailAddress); }
catch (Throwable $e) { $delivered=false; }
contact_reply($delivered ? 'A' : 'S');
