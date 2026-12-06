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
    echo '<section class="content"><h2>'.$tr('forum_heading').'</h2><p>'.$tr('forum_help').'</p>';
    if($notice!=='') echo '<p role="'.($error?'alert':'status').'">'.$notice.'</p>';
    if(!$connection) {echo '<p>'.$tr('forum_connect_first').' <a href="'.$h(sps_admin_module_url('telegram','assistant')).'">'.$tr('assistant_heading').'</a></p></section>';return;}
    if($code!==null) echo '<p>'.$tr('forum_code_help').'</p><pre>'.$h('/forumlink '.$code).'</pre>';
    $form=static function(string $action)use($url,$connection,$h): void {
        echo '<form method="post" class="settings-fields" action="'.$h($url).'">'.sps_admin_csrf_input().'<input type="hidden" name="act" value="saveforum"><input type="hidden" name="forum_action" value="'.$h($action).'"><input type="hidden" name="connection" value="'.$h($connection).'">';
    };
    $hidden=static fn(string $k,$v)=>'<input type="hidden" name="'.$h($k).'" value="'.$h($v).'">';
    $confirm=static fn(string $label)=>'<label><input type="checkbox" name="confirm" value="1" required> '.$tr($label).'</label>';
    $input=static fn(string $k,string $label,string $v='',string $placeholder='')=>'<label>'.$tr($label).'<input name="'.$h($k).'" value="'.$h($v).'" placeholder="'.$h($placeholder).'" required></label>';
    echo '<h3>'.$tr('forum_bind').'</h3>';
    $form('bind');echo $hidden('generation','none').$input('chat','forum_chat','','-1001234567890').$input('thread','forum_thread','','123').$input('block','forum_block','','42').$input('root','forum_root','','c-0123456789abcdef0123456789abcdef').$confirm('forum_confirm_public').'<button>'.$tr('forum_bind').'</button></form>';
    $mapPage=cms_discussion_bridge_page($db,'telegram',$connection,'map',cms_content_revision($_GET['maps_page']??1,1));
    echo '<h3>'.$tr('forum_mappings').'</h3>';
    foreach($mapPage['items'] as $m) {
        echo '<details'.(($_GET['forum_route']??null)===$m['route']?' open':'').'><summary>'.$h($m['chat'].' / '.$m['thread'].' · #'.$m['block'].' · '.$m['root']).' — '.$tr($m['active']?'accept_enabled':'accept_disabled').'</summary>';
        $form('bind');echo $hidden('generation',$m['generation']).$hidden('chat',$m['chat']).$hidden('thread',$m['thread']).$input('block','forum_block',(string)$m['block']).$hidden('root',$m['root']).$confirm('forum_confirm_public').'<button>'.$tr('forum_refresh').'</button></form>';
        if($m['active']) {$form('disable');echo $hidden('route',$m['route']).$hidden('generation',$m['generation']).$confirm('forum_confirm').'<button>'.$tr('forum_disable').'</button></form>';}
        $selected=($_GET['forum_route']??null)===$m['route'];
        $base=$url.'&maps_page='.$mapPage['number'].'&forum_route='.rawurlencode($m['route']);
        echo '<p><a href="'.$h($base).'">'.$tr('forum_pending').'</a></p>';
        $pending=$selected?cms_discussion_bridge_pending($db,'telegram',$connection,$m['root'],cms_content_revision($_GET['forum_page']??1,1)):['total'=>0];
        if($pending['total']) {
            echo '<h4>'.$tr('forum_pending').' ('.$h($pending['total']).')</h4>';
            foreach($pending['items'] as $r) {
                echo '<p>#'.$h($r['reply']).' · '.$tr($r['kind']==='pending'?'forum_uncertain':'forum_rejected').'</p>';
                $form('resolve');echo $hidden('root',$r['root']).$hidden('reply',$r['reply']).$hidden('attempt',$r['attempt']).$hidden('resolution','sent').$input('message','forum_message','','123').$confirm('forum_confirm_sent').'<button>'.$tr('forum_resolve_sent').'</button></form>';
                $form('resolve');echo $hidden('root',$r['root']).$hidden('reply',$r['reply']).$hidden('attempt',$r['attempt']).$hidden('resolution','missing').$confirm('forum_confirm_missing').'<button>'.$tr('forum_retry').'</button></form>';
            }
            if($pending['pages']>1) {
                $base.='&forum_page=';
                echo '<nav>';foreach(cms_block_page_links($pending['number'],$pending['pages'],static fn($n)=>$base.$n) as $n=>$link) echo '<a href="'.$h($link).'">'.$h($n).'</a> ';echo '</nav>';
            }
        }
        echo '</details>';
    }
    echo '<nav>';foreach(cms_block_page_links($mapPage['number'],$mapPage['pages'],static fn($n)=>$url.'&maps_page='.$n) as $n=>$link) echo '<a href="'.$h($link).'">'.$h($n).'</a> ';echo '</nav>';
    echo '<h3>'.$tr('forum_pair').'</h3><p>'.$tr('forum_pair_help').'</p>';
    $form('pair');echo $input('account','forum_account','','12').$input('external','forum_external','','123456789').$confirm('forum_confirm_identity').'<button>'.$tr('forum_pair').'</button></form>';
    echo '<h3>'.$tr('forum_links').'</h3>';
    $actorPage=cms_discussion_bridge_page($db,'telegram',$connection,'actor',cms_content_revision($_GET['actors_page']??1,1));
    foreach($actorPage['items'] as $a) {
        echo '<p>'.$h('#'.$a['account'].' ↔ '.$a['external']).'</p>';
        $form('revoke');echo $hidden('external',$a['external']).$hidden('generation',$a['generation']).$confirm('forum_confirm').'<button>'.$tr('forum_revoke').'</button></form>';
    }
    echo '<nav>';foreach(cms_block_page_links($actorPage['number'],$actorPage['pages'],static fn($n)=>$url.'&actors_page='.$n) as $n=>$link) echo '<a href="'.$h($link).'">'.$h($n).'</a> ';echo '</nav>';
    echo '</section>';
}
