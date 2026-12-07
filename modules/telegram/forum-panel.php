<?php
require_once __DIR__.'/forum.php';
function sps_tg_forum_panel(string $act): void {
    if(!defined('DR')||($GLOBALS['status']??null)!=='admin'||!Module::enabled('telegram')) throw new DomainException('Owner required.');
    $db=cms_db();$tr=static fn(string $k)=>cms_h(cms_mt('telegram',$k));$h='cms_h';$url=sps_admin_module_url('telegram','forum');
    header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
    $cfg=sps_bot_assistant_config();$connection=null;$notice='';$code=null;$error=false;
    try {$connection=sps_tg_forum_connection($cfg);}catch(DomainException $e){}
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        sps_admin_post();
        try {
            if(!cms_module_owner_session($db)||!sps_admin_transport_allowed(HTTPS,$_SERVER)||!$connection) throw new DomainException('Owner HTTPS and webhook required.');
            if(($_POST['confirm']??null)!=='1') throw new DomainException('Confirmation required.');
            $command=$_POST['forum_action']??null;$posted=$_POST['connection']??null;
            if(!is_string($posted)||!hash_equals($connection,$posted)) throw new DomainException('Connection changed.');
            // Do not reconcile while a provider call is actually running.
            $worker=null;
            if($command==='resolve') {
                $worker=sps_storage_lock(sps_private_area('delivery-workers').'/telegram.lock',true,false,true,true);
                if($worker===null) throw new DomainException('Delivery worker busy.');
            }
            $lock=null;
            try {
                $lock=sps_backup_lock(false);
                if($command==='bind') {
                    $chat=sps_tg_forum_id($_POST['chat']??null,true);$thread=sps_tg_forum_id($_POST['thread']??null);
                    if($thread==='1') throw new DomainException('Select a dedicated forum topic.');
                    sps_tg_forum_verify($cfg,$chat);
                }
                $code=cms_transaction($db,static function(PDO $db)use($command,$cfg,$connection): ?string {
                    sps_tg_forum_current($cfg);
                    if($command==='bind') {
                        $chat=sps_tg_forum_id($_POST['chat']??null,true);$thread=sps_tg_forum_id($_POST['thread']??null);
                        cms_discussion_bridge_map($db,'telegram',$connection,$chat,$thread,cms_content_revision($_POST['block']??null,1),cms_content_id($_POST['root']??null),$cfg['origin'],cms_plain_text($_POST['generation']??'none',32));
                    } elseif($command==='disable') {
                        cms_discussion_bridge_disable($db,'telegram',$connection,cms_plain_text($_POST['route']??null,64),cms_plain_text($_POST['generation']??null,32));
                    } elseif($command==='pair') {
                        return cms_discussion_bridge_issue($db,'telegram',$connection,cms_content_revision($_POST['account']??null,1),sps_tg_forum_id($_POST['external']??null),time());
                    } elseif($command==='revoke') {
                        if(!cms_discussion_bridge_revoke($db,'telegram',$connection,sps_tg_forum_id($_POST['external']??null),cms_plain_text($_POST['generation']??null,32))) throw new DomainException('Link changed.');
                    } elseif($command==='resolve') {
                        $resolution=$_POST['resolution']??null;
                        if(!is_string($resolution)) throw new InvalidArgumentException('Invalid resolution.');
                        cms_discussion_bridge_resolve($db,'telegram',$connection,cms_content_id($_POST['root']??null),cms_content_revision($_POST['reply']??null,1),cms_plain_text($_POST['attempt']??null,32),$resolution,$resolution==='sent'?sps_tg_forum_id($_POST['message']??null):null);
                    } else throw new InvalidArgumentException('Unknown forum action.');
                    return null;
                });
            } finally {if(is_resource($lock)) fclose($lock);if(is_resource($worker)) fclose($worker);}
            $notice=$tr('forum_saved');
        } catch(Throwable $e) {$error=true;$notice=$tr('forum_failed');error_log('CMS: Telegram forum administration rejected: '.get_class($e));}
    }
    $mapPage=$actorPage=['items'=>[],'number'=>1,'pages'=>1,'total'=>0];$pendingPage=['total'=>0];
    if($connection!==null) {
        try {
            [$mapPage,$actorPage,$pendingPage]=cms_transaction($db,static function(PDO $db)use($connection): array {
                $maps=cms_discussion_bridge_page($db,'telegram',$connection,'map',cms_content_revision($_GET['maps_page']??1,1));
                $actors=cms_discussion_bridge_page($db,'telegram',$connection,'actor',cms_content_revision($_GET['actors_page']??1,1));
                $pending=['total'=>0];
                foreach($maps['items'] as $map) if(($_GET['forum_route']??null)===$map['route']) {
                    $pending=cms_discussion_bridge_pending($db,'telegram',$connection,$map['root'],cms_content_revision($_GET['forum_page']??1,1));
                    break;
                }
                return [$maps,$actors,$pending];
            });
        } catch(Throwable $e) {
            $error=true;$notice=$tr('forum_failed');$connection=null;
            error_log('CMS: Telegram forum overview unavailable: '.get_class($e));
        }
    }
    require DR.'/templates/admin/modules/telegram/forum.php';
}
