<?php
require_once __DIR__.'/forum.php';
require_once dirname(__DIR__,2).'/system/core/module-api.php';

function sps_max_forum_panel(): void {
    $db=cms_db();
    if(!defined('HTTPS')||!HTTPS||!cms_module_owner_session($db)||!Module::enabled('max')) {http_response_code(403);return;}
    header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
    $h='cms_h';$tr=static fn(string $k)=>cms_h(cms_mt('max',$k));$ct=static fn(string $k)=>cms_h(cms_t($k));
    $url=sps_admin_module_url('max','forum');$cfg=sps_bot_max_forum_config();$notice='';$code=null;$remote=null;$error=false;
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        sps_admin_post();
        try {
            if(!sps_admin_transport_allowed(HTTPS,$_SERVER)) throw new DomainException('Owner HTTPS required.');
            $command=$_POST['forum_action']??null;$stamp=$_POST['stamp']??null;
            if(!is_string($command)||!is_string($stamp)||!hash_equals(sps_max_forum_stamp($cfg),$stamp)||
                ($command!=='status'&&($_POST['confirm']??null)!=='1')) throw new DomainException('MAX settings changed or not confirmed.');
            $worker=sps_storage_lock(sps_private_area('delivery-workers').'/max.lock',true,false,true,true);
            if($worker===null) throw new DomainException('MAX delivery worker busy.');
            $lock=null;
            try {
                $lock=sps_backup_lock(false);
                if(in_array($command,['status','connect','disconnect','disable-local'],true)) $remote=sps_max_forum_control($command,$stamp);
                else {
                    $connection=sps_max_forum_connection($cfg);
                    if($command==='bind') sps_max_forum_verify($cfg,sps_max_forum_id($_POST['chat']??null,true));
                    $code=cms_transaction($db,static function(PDO $db)use($cfg,$connection,$command): ?string {
                        sps_max_forum_current($cfg);
                        if($command==='bind') {
                            cms_discussion_bridge_map($db,'max',$connection,sps_max_forum_id($_POST['chat']??null,true),'group',
                                cms_content_revision($_POST['block']??null,1),cms_content_id($_POST['root']??null),$cfg['origin'],cms_plain_text($_POST['generation']??null,32));
                        } elseif($command==='disable') {
                            cms_discussion_bridge_disable($db,'max',$connection,cms_plain_text($_POST['route']??null,64),cms_plain_text($_POST['generation']??null,32));
                        } elseif($command==='pair') {
                            return cms_discussion_bridge_issue($db,'max',$connection,cms_content_revision($_POST['account']??null,1),sps_max_forum_id($_POST['external']??null),time());
                        } elseif($command==='revoke') {
                            if(!cms_discussion_bridge_revoke($db,'max',$connection,sps_max_forum_id($_POST['external']??null),cms_plain_text($_POST['generation']??null,32)))
                                throw new DomainException('MAX link changed.');
                        } elseif($command==='resolve') {
                            $resolution=$_POST['resolution']??null;
                            if(!in_array($resolution,['sent','missing'],true)) throw new InvalidArgumentException('Invalid resolution.');
                            cms_discussion_bridge_resolve($db,'max',$connection,cms_content_id($_POST['root']??null),
                                cms_content_revision($_POST['reply']??null,1),cms_plain_text($_POST['attempt']??null,32),$resolution,
                                $resolution==='sent'?sps_max_forum_mid($_POST['message']??null):null);
                        } else throw new InvalidArgumentException('Unknown MAX forum action.');
                        return null;
                    });
                }
            } finally {if(is_resource($lock)) fclose($lock);fclose($worker);}
            $notice=$ct('settings_saved_notice');
        } catch(Throwable $e) {$error=true;$notice=$tr('forum_failed');error_log('CMS: MAX administration refused: '.get_class($e));}
        $cfg=sps_bot_max_forum_config();
    }
    $page=static function(string $key): int {
        return filter_var($_GET[$key]??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    };
    $connection=null;$maps=$actors=['items'=>[],'pages'=>1,'number'=>1];$pending=['items'=>[],'pages'=>1,'number'=>1];
    try {$connection=sps_max_forum_connection($cfg);}catch(DomainException $e){}
    if($connection!==null) {
        try {
            [$maps,$actors,$pending]=cms_transaction($db,static function(PDO $db)use($cfg,$connection,$page): array {
                sps_max_forum_current($cfg);
                $maps=cms_discussion_bridge_page($db,'max',$connection,'map',$page('maps_page'));
                $actors=cms_discussion_bridge_page($db,'max',$connection,'actor',$page('actors_page'));
                $pending=['items'=>[],'pages'=>1,'number'=>1];
                foreach($maps['items'] as $map) if(($_GET['route']??null)===$map['route']) {
                    $pending=cms_discussion_bridge_pending($db,'max',$connection,$map['root'],$page('pending_page'));break;
                }
                return [$maps,$actors,$pending];
            });
        } catch(Throwable $e) {
            $connection=null;$error=true;$notice=$tr('forum_failed');
            error_log('CMS: MAX forum overview unavailable: '.get_class($e));
        }
    }
    require DR.'/templates/admin/modules/max/forum.php';
}
