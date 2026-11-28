<?php
require dirname(__DIR__).'/system/global.dat';
require_once DR.'/system/admin-entry.php';
if (!cms_login_owner_entry_allowed('direct',$Config)) {http_response_code(404);exit;}
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
$result=cms_owner_login_attempt($Config,'direct',$_POST['login']??'owner',$_POST['password_form']??null,
    $_POST['factor_code']??'',$_POST['login_csrf']??null);
if ($result==='ok') {header('Location: /vid/index.php',true,303);exit;}
http_response_code(cms_owner_login_status($result));
$loginNotice=cms_t('login_failed');
$status='gost';
require DR.'/templates/admin/start.php';
