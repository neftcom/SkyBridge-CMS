<?php
if(!defined('DR')||($GLOBALS['status']??null)!=='admin') {http_response_code(403);return;}
    $hidden=static fn(string $key,$value)=>'<input type="hidden" name="'.$h($key).'" value="'.$h($value).'">';
    $form=static function(string $action)use($h,$hidden,$url,$cfg): void {
        echo '<form method="post" class="settings-fields" action="'.$h($url).'">'.sps_admin_csrf_input().$hidden('act','saveforum').$hidden('forum_action',$action).$hidden('stamp',sps_max_forum_stamp($cfg));
    };
    $input=static fn(string $key,string $label,string $value='',string $example='')=>'<label>'.$tr($label).'<input name="'.$h($key).'" value="'.$h($value).'" placeholder="'.$h($example).'" required></label>';
    $confirm=static fn(string $key)=>'<label><input type="checkbox" name="confirm" value="1" required> '.$tr($key).'</label>';
    $button=static fn(string $key)=>'<button type="submit">'.$tr($key).'</button></form>';
    $pages=static function(array $p,string $base)use($h): void {
        if($p['pages']<=1) return;
        echo '<nav>';foreach(cms_block_page_links($p['number'],$p['pages'],static fn($n)=>$base.$n) as $n=>$link) echo '<a href="'.$h($link).'">'.$h($n).'</a> ';echo '</nav>';
    };
    echo '<section class="content"><h2>'.$tr('technical.forum').'</h2><p>'.$tr('forum_help').'</p>';
    if($notice!=='') echo '<p role="'.($error?'alert':'status').'">'.$notice.'</p>';
    echo '<p><a href="core.php?view=messaging_connections">'.$ct('messaging_connections').'</a> · <a href="core.php?view=network_connections">'.$ct('network_connections').'</a></p>';
    echo '<h3>'.$tr('forum_receiver').'</h3><p>'.$tr($cfg['accept']?'forum_local_active':'forum_local_inactive').'</p>';
    if($remote!==null) {
        echo '<p>'.$tr($remote['registered']===true?'forum_remote_registered':($remote['registered']===false?'forum_remote_absent':'forum_remote_unknown')).'</p>';
        if($remote['other']||$remote['different']) echo '<p role="alert">'.$tr('forum_remote_other').'</p>';
    }
    if($remote===null&&$cfg['bot_id']!==''&&!$cfg['accept']) echo '<p role="alert">'.$tr('forum_remote_unknown').'</p>';
    if($cfg['token']!=='') {
        foreach(['status'=>'forum_check','connect'=>'forum_connect','disconnect'=>'forum_disconnect','disable-local'=>'forum_disable_local'] as $action=>$label) {
            $form($action);if($action!=='status') echo $confirm('forum_confirm');echo $button($label);
        }
    } else echo '<p>'.$ct('messaging_save_token_first').'</p>';
    if($connection===null) {echo '</section>';return;}
    if($code!==null) echo '<p>'.$tr('forum_code').'</p><pre>'.$h('/forumlink '.$code).'</pre>';
    echo '<h3>'.$tr('forum_mappings').'</h3>';
    $form('bind');echo $hidden('generation','none').$input('chat','forum_chat','','-123456789').$input('block','forum_block','','42').
        $input('root','forum_root','','c-0123456789abcdef0123456789abcdef').$confirm('forum_public_confirm').$button('forum_bind');
    foreach($maps['items'] as $m) {
        $selected=($_GET['route']??null)===$m['route'];
        echo '<details'.($selected?' open':'').'><summary>'.$h($m['chat'].' · #'.$m['block'].' · '.$m['root']).' — '.$tr($m['active']?'forum_mapping_active':'forum_mapping_inactive').'</summary>';
        $form('bind');echo $hidden('generation',$m['generation']).$hidden('chat',$m['chat']).$hidden('root',$m['root']).$input('block','forum_block',(string)$m['block']).$confirm('forum_public_confirm').$button('forum_refresh');
        if($m['active']) {$form('disable');echo $hidden('route',$m['route']).$hidden('generation',$m['generation']).$confirm('forum_confirm').$button('forum_disable');}
        $base=$url.'&maps_page='.$maps['number'].'&route='.rawurlencode($m['route']);
        echo '<p><a href="'.$h($base).'">'.$tr('forum_pending').'</a></p>';
        if($selected) {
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
    foreach($actors['items'] as $a) {
        echo '<p>'.$h('#'.$a['account'].' ↔ '.$a['external']).'</p>';
        $form('revoke');echo $hidden('external',$a['external']).$hidden('generation',$a['generation']).$confirm('forum_confirm').$button('forum_revoke');
    }
    $pages($actors,$url.'&actors_page=');
    echo '</section>';
