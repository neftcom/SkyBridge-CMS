<?php
require __DIR__.'/system/global.dat';
header('Cache-Control: private, no-store');header('Content-Type: text/html; charset=utf-8');
if (!HTTPS) {http_response_code(403);exit('HTTPS required.');}
require_once DR.'/templates/base-minimal/chrome.php';
$method=$_SERVER['REQUEST_METHOD']??'GET';
$notice='';$error=false;
if (!in_array($method,['GET','HEAD','POST'],true)) {header('Allow: GET, HEAD, POST');http_response_code(405);exit;}
try {
    if ($method==='POST') {
        if (!sps_same_origin()) throw new DomainException('Request denied.');
        if ($act==='login'&&!$User->authorized) {
            $token=$_COOKIE['__Host-cms_login']??null;$csrf=$_POST['csrf']??null;
            if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($csrf)||!hash_equals($token,$csrf))
                throw new DomainException('Request denied.');
            if (!sps_user_login_with_password($_POST['login']??null,$_POST['password']??null))
                throw new DomainException(cms_t('login_failed'));
            setcookie('__Host-cms_login','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        } elseif ($act==='logout'&&$User->authorized) {
            cms_user_require_post();
            sps_user_session_revoke($_COOKIE['__Host-cms_user']??null);
            setcookie('__Host-cms_user','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        } else throw new DomainException('Request denied.');
        header('Location: '.cms_local_path('/account.php'),true,303);exit;
    }
} catch(Throwable $e) {
    $error=true;$notice=$e instanceof DomainException?$e->getMessage():cms_t('unavailable');
    http_response_code($e instanceof DomainException?403:503);
}
$csrf=$User->authorized?cms_user_csrf():bin2hex(random_bytes(32));
if (!$User->authorized) setcookie('__Host-cms_login',$csrf,['expires'=>time()+900,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
$vm=['title'=>cms_t('account'),'login'=>$User->authorized?(string)$User->login:'',
    'authorized'=>$User->authorized,'notice'=>$notice,'error'=>$error,'csrf'=>$csrf];
$page=Page::find($Config->indexPage,$Config);
if (!$page) {http_response_code(503);exit;}
require DR.'/templates/base-minimal/account.php';
ob_end_flush();
