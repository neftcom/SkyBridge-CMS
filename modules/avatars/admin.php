<?php
// SPDX-License-Identifier: MIT
if (!defined('DR')||($status??'')!=='admin'||!Module::enabled('avatars')) {http_response_code(403);return;}
require_once __DIR__.'/model.php';
require_once DR.'/system/core/account-avatar.php';
$url=sps_admin_module_url('avatars');$notice='';$error=false;
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
    sps_admin_post();
    try {
        require_once DR.'/system/content-backup.php';
        $lock=sps_backup_lock(false);
        try {cms_avatars_settings_save($_POST['mode']??null,$_POST['revision']??null);}
        finally {fclose($lock);}
        header('Location: '.$url.(str_contains($url,'?')?'&':'?').'saved=1',true,303);exit;
    } catch (DomainException|InvalidArgumentException $e) {$notice=$e->getMessage();$error=true;http_response_code(409);}
    catch (Throwable $e) {$notice=cms_t('settings_save_failed');$error=true;http_response_code(503);error_log('CMS: avatar settings write failed');}
}
try {$settings=cms_avatars_settings();} catch (Throwable $e) {http_response_code(503);echo '<p role="alert">'.cms_h(cms_t('unavailable')).'</p>';return;}
if (!$error&&($_GET['saved']??null)==='1') $notice=cms_t('settings_saved_notice');
$collections=cms_avatars_collections();$keys=[];
foreach($collections as $items) foreach(array_keys($items) as $key) $keys[]=(string)$key;
$images=cms_avatars_svgs($keys);$neutral=cms_account_avatar_neutral();
require DR.'/templates/admin/modules/avatars/panel.php';
