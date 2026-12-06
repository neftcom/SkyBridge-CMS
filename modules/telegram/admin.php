<?php
if (!defined('DR')||($status??'')!=='admin'||($MODULE??'')!=='telegram'||!Module::enabled('telegram')) {http_response_code(403);return;}
require_once DR.'/system/messaging/service.php';
function tg_h($s) {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
if(in_array($act,['forum','saveforum'],true)) {
    require_once __DIR__.'/forum-panel.php';
    sps_tg_forum_panel($act);
    return;
}
$assistantView=in_array($act,['assistant','saveassistant'],true);
if ($assistantView) {
    require_once __DIR__.'/assistant-panel.php';$result=null;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        sps_admin_post();
        try {
            $action=$_POST['assistant_action'] ?? '';
            if (!is_string($action)) throw new InvalidArgumentException(cms_t('request_rejected'));
            $result=sps_assistant_connection($action,$_POST);
        } catch (Throwable $e) {echo '<p role="alert">'.tg_h($e instanceof RuntimeException||$e instanceof InvalidArgumentException?$e->getMessage():cms_t('block_error')).'</p>';}
    }
    try {sps_assistant_panel(sps_admin_csrf_input(),$result);} catch(Throwable $e) {echo '<p role="alert">'.tg_h(cms_mt('telegram','assistant_unavailable')).'</p>';}
    return;
}
$service='telegram';
require DR.'/system/messaging/admin-publication.php';
