<?php
if(!defined('DR')||($GLOBALS['status']??null)!=='admin') {http_response_code(403);return;}
require_once DR.'/system/network/profiles.php';
require_once DR.'/system/core/module-api.php';
require_once DR.'/system/content-backup.php';

$db=cms_db();
if(!defined('HTTPS')||!HTTPS||!cms_module_owner_session($db)) {http_response_code(403);return;}
header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
$targets=cms_network_targets();$notice='';$error=false;$probe=null;$tested=null;
$h='cms_h';$tr=static fn(string $id)=>cms_h(cms_t($id));
try {
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        sps_admin_post();
        $action=$_POST['network_action']??null;
        if(!is_string($action)) throw new InvalidArgumentException('Invalid action.');
        if($action==='probe') {
            $tested=$_POST['target']??null;$revision=$_POST['revision']??null;
            if(!is_string($tested)||!isset($targets[$tested])||!cms_network_hex($revision)||!hash_equals(cms_network_state()['revision'],$revision))
                throw new DomainException('Network target changed.');
            $probe=cms_network_probe($tested);
        } else {
            $lock=sps_backup_lock(false);
            try {cms_transaction($db,static function(PDO $db)use($action): void {cms_network_write($db,$action,$_POST);});}
            finally {fclose($lock);}
            $notice=$tr('settings_saved_notice');
        }
    }
} catch(Throwable $e) {
    $error=true;$notice=$tr('network_settings_failed');
    // Never log a submitted password, proxy address, exception message,
    // provider URL or credentials. The administrator receives a safe status.
    error_log('CMS: network settings operation failed: '.get_class($e));
}
try {$model=cms_network_public_model(cms_network_state(),$targets);}
catch(Throwable $e) {echo '<section class="content"><p role="alert">'.$tr('network_settings_failed').'</p></section>';return;}
$url='core.php?view=network_connections';
$modes=['environment'=>'network_mode_environment','direct'=>'network_mode_direct','http'=>'network_mode_http','https'=>'network_mode_https','socks5'=>'network_mode_socks5','socks5h'=>'network_mode_socks5h'];
$hidden=static fn(string $key,$value)=>'<input type="hidden" name="'.$h($key).'" value="'.$h($value).'">';
$form=static function(string $action)use($url,$hidden,$model,$h): void {
    echo '<form method="post" class="settings-fields" action="'.$h($url).'">'.sps_admin_csrf_input().$hidden('network_action',$action).$hidden('revision',$model['revision']);
};
$input=static fn(string $name,string $label,string $value='',string $placeholder='',string $extra='')=>'<label>'.$tr($label).'<input name="'.$h($name).'" value="'.$h($value).'" placeholder="'.$h($placeholder).'" '.$extra.'></label>';
$profile=static function(string $id,array $p)use($tr,$h,$modes,$form,$hidden,$input): void {
    $r=$p['route'];$form('profile-save');echo $hidden('profile_id',$id).$input('label','name',$p['label'],'Office route','required maxlength="100"');
    echo '<label>'.$tr('network_route_mode').'<select name="mode">';
    foreach($modes as $mode=>$label) echo '<option value="'.$h($mode).'"'.($r['mode']===$mode?' selected':'').'>'.$tr($label).'</option>';
    echo '</select></label><div class="settings-grid">'.
        $input('host','network_proxy_host',$r['host']??'','proxy.example.org','maxlength="253"').
        $input('port','network_proxy_port',isset($r['port'])?(string)$r['port']:'','1080','type="number" min="1" max="65535"').
        $input('proxy_user','network_proxy_user',$r['user']??'','','maxlength="255" autocomplete="off"').
        '<label>'.$tr('password').'<input type="password" name="proxy_password" maxlength="255" autocomplete="new-password"></label></div>';
    if(!empty($p['has_password'])) echo '<p>'.$tr('network_password_set').'</p>';
    echo '<label>'.$tr('network_password_action').'<select name="credential_action">';
    foreach(['keep'=>'network_password_keep','replace'=>'network_password_replace','clear'=>'network_password_clear'] as $value=>$label)
        echo '<option value="'.$h($value).'">'.$tr($label).'</option>';
    echo '</select></label><p>'.$tr('network_proxy_help').'</p><button>'.$tr('save').'</button></form>';
};
echo '<section class="content"><h2>'.$tr('network_connections').'</h2><p>'.$tr('network_help').'</p>';
if($notice!=='') echo '<p role="'.($error?'alert':'status').'">'.$notice.'</p>';
echo '<h3>'.$tr('network_profiles').'</h3><details><summary>'.$tr('network_add_profile').'</summary>';
$profile('',['label'=>'','route'=>['mode'=>'socks5h'],'has_password'=>false]);echo '</details>';
foreach($model['profiles'] as $id=>$p) {
    echo '<details><summary>'.$h($p['label']).' · '.$tr($modes[$p['route']['mode']]).'</summary>';
    $profile($id,$p);
    $assigned=in_array($id,array_column($model['bindings'],'profile'),true);
    if(!$assigned) {
        $form('profile-delete');echo $hidden('profile_id',$id).'<label><input type="checkbox" name="confirm" value="1" required> '.$tr('network_delete_confirm').'</label><button>'.$tr('delete').'</button></form>';
    } else echo '<p>'.$tr('network_profile_in_use').'</p>';
    echo '</details>';
}
echo '<h3>'.$tr('network_bindings').'</h3><p>'.$tr('network_probe_help').'</p>';
$choices=['environment'=>$tr('network_mode_environment'),'direct'=>$tr('network_mode_direct')];
foreach($model['profiles'] as $id=>$p) $choices[$id]=$h($p['label']).' · '.$tr($modes[$p['route']['mode']]);
foreach($targets as $id=>$target) {
    $selected=$model['bindings'][$id]['profile']??'environment';
    echo '<fieldset><legend>'.$h($target['label']).' · '.$h($target['host']).'</legend>';
    $form('bind');echo $hidden('target',$id).'<label>'.$tr('network_route_mode').'<select name="binding">';
    foreach($choices as $value=>$label) echo '<option value="'.$h($value).'"'.($selected===$value?' selected':'').'>'.$label.'</option>';
    echo '</select></label><button>'.$tr('save').'</button></form>';
    $form('probe');echo $hidden('target',$id).'<button>'.$tr('network_probe').'</button></form>';
    if($tested===$id&&$probe!==null) {
        echo '<p role="status">'.($probe['errno']===0&&$probe['http']>=100?$tr('network_https_observed'):$tr('network_probe_failed')).' · HTTP '.$h($probe['http']).' · cURL '.$h($probe['errno']).' · '.$h($probe['elapsed_ms']).' ms</p>';
    }
    echo '</fieldset>';
}
echo '</section>';
