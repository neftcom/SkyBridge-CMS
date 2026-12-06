<?php
require_once __DIR__.'/forum.php';
require_once dirname(__DIR__,2).'/system/core/module-api.php';

function sps_max_forum_panel(): void {
    $db=cms_db();
    if(!defined('HTTPS')||!HTTPS||!cms_module_owner_session($db)||!Module::enabled('max')) {http_response_code(403);return;}
    header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
    $h='cms_h';$tr=static fn(string $k)=>cms_h(cms_mt('max',$k));$ct=static fn(string $k)=>cms_h(cms_t($k));
    $url=sps_admin_module_url('max','forum');$cfg=sps_bot_max_forum_config();$notice='';$code=null;$remote=null;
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
        } catch(Throwable $e) {$notice=$tr('forum_failed');error_log('CMS: MAX administration refused: '.get_class($e));}
        $cfg=sps_bot_max_forum_config();
    }
    $hidden=static fn(string $key,$value)=>'<input type="hidden" name="'.$h($key).'" value="'.$h($value).'">';
    $form=static function(string $action)use($h,$hidden,$url,$cfg): void {
        echo '<form method="post" class="settings-fields" action="'.$h($url).'">'.sps_admin_csrf_input().$hidden('act','saveforum').$hidden('forum_action',$action).$hidden('stamp',sps_max_forum_stamp($cfg));
    };
    $input=static fn(string $key,string $label,string $value='',string $example='')=>'<label>'.$tr($label).'<input name="'.$h($key).'" value="'.$h($value).'" placeholder="'.$h($example).'" required></label>';
    $confirm=static fn(string $key)=>'<label><input type="checkbox" name="confirm" value="1" required> '.$tr($key).'</label>';
    $button=static fn(string $key)=>'<button type="submit">'.$tr($key).'</button></form>';
    $page=static function(string $key): int {
        return filter_var($_GET[$key]??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
    };
    $pages=static function(array $p,string $base)use($h): void {
        if($p['pages']<=1) return;
        echo '<nav>';foreach(cms_block_page_links($p['number'],$p['pages'],static fn($n)=>$base.$n) as $n=>$link) echo '<a href="'.$h($link).'">'.$h($n).'</a> ';echo '</nav>';
    };
    echo '<section class="content"><h2>'.$tr('technical.forum').'</h2><p>'.$tr('forum_help').'</p>';
    if($notice!=='') echo '<p role="status">'.$notice.'</p>';
    echo '<p><a href="core.php?view=messaging_connections">'.$ct('messaging_connections').'</a> · <a href="core.php?view=network_connections">'.$ct('network_connections').'</a></p>';
    echo '<h3>'.$tr('forum_receiver').'</h3><p>'.$tr($cfg['accept']?'forum_local_active':'forum_local_inactive').'</p>';
    if($remote!==null) {
        echo '<p>'.$tr($remote['registered']===true?'forum_remote_registered':($remote['registered']===false?'forum_remote_absent':'forum_remote_unknown')).'</p>';
        if($remote['other']||$remote['different']) echo '<p role="alert">'.$tr('forum_remote_other').'</p>';
    }
    if($cfg['token']!=='') {
        foreach(['status'=>'forum_check','connect'=>'forum_connect','disconnect'=>'forum_disconnect','disable-local'=>'forum_disable_local'] as $action=>$label) {
            $form($action);if($action!=='status') echo $confirm('forum_confirm');echo $button($label);
        }
    } else echo '<p>'.$ct('messaging_save_token_first').'</p>';
    try {$connection=sps_max_forum_connection($cfg);}catch(DomainException $e){echo '</section>';return;}
    if($code!==null) echo '<p>'.$tr('forum_code').'</p><pre>'.$h('/forumlink '.$code).'</pre>';
    echo '<h3>'.$tr('forum_mappings').'</h3>';
    $form('bind');echo $hidden('generation','none').$input('chat','forum_chat','','-123456789').$input('block','forum_block','','42').
        $input('root','forum_root','','c-0123456789abcdef0123456789abcdef').$confirm('forum_public_confirm').$button('forum_bind');
    $maps=cms_discussion_bridge_page($db,'max',$connection,'map',$page('maps_page'));
    foreach($maps['items'] as $m) {
        $selected=($_GET['route']??null)===$m['route'];
        echo '<details'.($selected?' open':'').'><summary>'.$h($m['chat'].' · #'.$m['block'].' · '.$m['root']).' — '.$tr($m['active']?'forum_mapping_active':'forum_mapping_inactive').'</summary>';
        $form('bind');echo $hidden('generation',$m['generation']).$hidden('chat',$m['chat']).$hidden('root',$m['root']).$input('block','forum_block',(string)$m['block']).$confirm('forum_public_confirm').$button('forum_refresh');
        if($m['active']) {$form('disable');echo $hidden('route',$m['route']).$hidden('generation',$m['generation']).$confirm('forum_confirm').$button('forum_disable');}
        $base=$url.'&maps_page='.$maps['number'].'&route='.rawurlencode($m['route']);
        echo '<p><a href="'.$h($base).'">'.$tr('forum_pending').'</a></p>';
        if($selected) {
            $pending=cms_discussion_bridge_pending($db,'max',$connection,$m['root'],$page('pending_page'));
            foreach($pending['items'] as $row) {
                echo '<p>#'.$h($row['reply']).' · '.$h($row['kind']).'</p>';
                foreach(['sent'=>'forum_mark_sent','missing'=>'forum_retry'] as $resolution=>$label) {
                    $form('resolve');echo $hidden('root',$row['root']).$hidden('reply',$row['reply']).$hidden('attempt',$row['attempt']).$hidden('resolution',$resolution);
                    if($resolution==='sent') echo $input('message','forum_message','','mid.123');
                    echo $confirm($resolution==='sent'?'forum_sent_confirm':'forum_missing_confirm').$button($label);
                }
            }
            $pages($pending,$base.'&pending_page=');
        }
        echo '</details>';
    }
    $pages($maps,$url.'&maps_page=');
    echo '<h3>'.$tr('forum_links').'</h3>';
    $form('pair');echo $input('account','forum_account','','12').$input('external','forum_external','','123456789').$confirm('forum_identity_confirm').$button('forum_pair');
    $actors=cms_discussion_bridge_page($db,'max',$connection,'actor',$page('actors_page'));
    foreach($actors['items'] as $a) {
        echo '<p>'.$h('#'.$a['account'].' ↔ '.$a['external']).'</p>';
        $form('revoke');echo $hidden('external',$a['external']).$hidden('generation',$a['generation']).$confirm('forum_confirm').$button('forum_revoke');
    }
    $pages($actors,$url.'&actors_page=');
    echo '</section>';
}
