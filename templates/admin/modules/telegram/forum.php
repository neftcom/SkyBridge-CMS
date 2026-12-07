<?php
if(!defined('DR')||($GLOBALS['status']??null)!=='admin') {http_response_code(403);return;}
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

    echo '<h3>'.$tr('forum_mappings').'</h3>';
    foreach($mapPage['items'] as $m) {
        echo '<details'.(($_GET['forum_route']??null)===$m['route']?' open':'').'><summary>'.$h($m['chat'].' / '.$m['thread'].' · #'.$m['block'].' · '.$m['root']).' — '.$tr($m['active']?'accept_enabled':'accept_disabled').'</summary>';
        $form('bind');echo $hidden('generation',$m['generation']).$hidden('chat',$m['chat']).$hidden('thread',$m['thread']).$input('block','forum_block',(string)$m['block']).$hidden('root',$m['root']).$confirm('forum_confirm_public').'<button>'.$tr('forum_refresh').'</button></form>';
        if($m['active']) {$form('disable');echo $hidden('route',$m['route']).$hidden('generation',$m['generation']).$confirm('forum_confirm').'<button>'.$tr('forum_disable').'</button></form>';}
        $selected=($_GET['forum_route']??null)===$m['route'];
        $base=$url.'&maps_page='.$mapPage['number'].'&forum_route='.rawurlencode($m['route']);
        echo '<p><a href="'.$h($base).'">'.$tr('forum_pending').'</a></p>';
        $pending=$selected?$pendingPage:['total'=>0];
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

    foreach($actorPage['items'] as $a) {
        echo '<p>'.$h('#'.$a['account'].' ↔ '.$a['external']).'</p>';
        $form('revoke');echo $hidden('external',$a['external']).$hidden('generation',$a['generation']).$confirm('forum_confirm').'<button>'.$tr('forum_revoke').'</button></form>';
    }
    echo '<nav>';foreach(cms_block_page_links($actorPage['number'],$actorPage['pages'],static fn($n)=>$url.'&actors_page='.$n) as $n=>$link) echo '<a href="'.$h($link).'">'.$h($n).'</a> ';echo '</nav>';
    echo '</section>';
