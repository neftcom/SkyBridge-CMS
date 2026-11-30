<?php
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once dirname(__DIR__,2).'/ai/client.php';
header('Cache-Control: private, no-store');
$secure=sps_admin_transport_allowed(HTTPS,$_SERVER);$message='';$search=$fetch=null;
try {
    $search=cms_ai_web_access(cms_ai_resolve('site-editor','web-search'),'web-search');
    $fetch=cms_ai_web_access(cms_ai_resolve('site-editor','web-fetch'),'web-fetch');
} catch(Throwable $e) {$search=$fetch=null;}
try {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        sps_admin_post();
        if (!$secure) throw new DomainException('Secure transport required.');
        $action=$_POST['action']??null;
        if ($action==='clear') unset($_SESSION['ai_research']);
        else {
            if (($_POST['consent']??null)!=='1'||!is_string($_POST['stamp']??null)) throw new InvalidArgumentException('Explicit consent required.');
            if ($action==='search') {
                if ($search===null||$_POST['stamp']!==$search['stamp']) throw new DomainException('Search authorization changed.');
                $count=filter_var($_POST['count']??null,FILTER_VALIDATE_INT);
                $result=cms_ai_web('site-editor','web-search',['query'=>$_POST['query']??null,'count'=>$count],$_POST['stamp']);
                $_SESSION['ai_research']=$result+['query'=>$_POST['query'],'access'=>$search,'revision'=>bin2hex(random_bytes(16))];
            } elseif ($action==='fetch') {
                $state=$_SESSION['ai_research']??[];
                $url=cms_ai_web_selection($state,$_POST,$search,$fetch);
                $page=cms_ai_web('site-editor','web-fetch',['url'=>$url],$_POST['stamp']);
                $_SESSION['ai_research']['page']=$page;
            } else throw new InvalidArgumentException('Unknown research action.');
        }
        header('Location: core.php?view=ai_research',true,303);exit;
    }
} catch(Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException?422:($e instanceof DomainException?409:503));
    $message=cms_t('research_error');
}
$state=$_SESSION['ai_research']??null;
require __DIR__.'/research-panel.php';
