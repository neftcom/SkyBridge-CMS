<?php
if (!defined('DR')||($status??'')!=='admin') {http_response_code(403);exit;}
require_once __DIR__.'/model.php';
$state=$_GET['state']??'pending';if(!is_string($state)||!in_array($state,['pending','public','hidden'],true))$state='pending';
$notice='';
try {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        sps_admin_post();
        if ($act!=='moderate') throw new InvalidArgumentException('Unknown action.');
        cms_forum_moderate($_POST);header('Location: module.php?module=forum&state='.rawurlencode($state),true,303);exit;
    }
} catch(Throwable $e) {$notice=cms_t('block_error');http_response_code(409);}
try {$vm=cms_forum_moderation($state,filter_var($_GET['p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1)+['csrf'=>$_SESSION['csrf'],'notice'=>$notice];}
catch(Throwable $e){$vm=['notice'=>cms_t('unavailable')];http_response_code(503);}
require DR.'/templates/admin/forum.php';
