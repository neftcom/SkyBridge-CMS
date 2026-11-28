<?php
// SPDX-License-Identifier: MIT
// Delivery adapter. The browser submits a typed projection and a page-bound
// token; the module alone chooses its configured recipients.
require_once __DIR__.'/core/translations.php';
require_once __DIR__.'/site-templates.php';
require_once __DIR__.'/contact-limit.php';
require_once DR.'/modules/contact-inbox/form.php';
require_once DR.'/modules/contact-inbox/delivery.php';
function cms_contact_result(string $result,int $statusCode,string $back='/'): never {
    http_response_code($statusCode);
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex, nofollow');
    $message=cms_mt('contact-inbox','result_'.$result,cms_t('block_error'));
    if (str_contains((string)($_SERVER['HTTP_ACCEPT']??''),'text/html')) {
        header('Content-Type: text/html; charset=utf-8');
        require DR.'/templates/base-minimal/form-result.php';
    } else {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status'=>$result],JSON_THROW_ON_ERROR);
    }
    exit;
}
Module::guardHttp($contactEndpoint,$status);
if (!HTTPS||!sps_same_origin()) cms_contact_result('denied',403);
require_once DR.'/system/media-upload.php';
sps_media_check_request_size();
if ((int)($_SERVER['CONTENT_LENGTH']??0)>131072) cms_contact_result('invalid',413);
$uid=$_POST['page_uid']??null;
if (!is_string($uid)||!preg_match('/^[a-f0-9]{32}$/D',$uid)||
    !cms_form_csrf_valid('contact:'.$uid,$_POST['csrf']??null)) cms_contact_result('denied',403);
try {
    $slug=cms_page_by_uid($uid);
    $source=$slug===null?null:Page::find($slug,$Config);
    if (!$source||!$source->visibleTo($User)||
        sps_site_layout_handler($Config->template,$source->template)!=='base-minimal.contacts')
        cms_contact_result('denied',403);
    $back=sps_site_page_path($slug);
    $settings=sps_contact_settings();
    $channels=sps_contact_channels($settings);
    if (!$channels) cms_contact_result('unavailable',503,$back);
    $fields=cms_contact_form_fields($channels);
    $values=cms_form_values($fields,$_POST['values']??null);
    $directory=sps_contact_dir();
    if (!sps_contact_allowed($directory,IP,time())) cms_contact_result('limit',429,$back);
    $destination=$values['channel'];
    $id=bin2hex(random_bytes(16));
    $body=cms_contact_form_message($fields,$values);
    $record=sps_contact_record($body,$values['email'],[$destination=>$settings[$destination]],'');
    sps_contact_enqueue($directory,$id,$record);
} catch(InvalidArgumentException) {
    cms_contact_result('invalid',422,$back??'/');
} catch(Throwable $failure) {
    error_log('CMS: form storage unavailable: '.get_class($failure));
    cms_contact_result('unavailable',503,$back??'/');
}
try {$sent=sps_contact_process($id,'');}
catch(Throwable) {$sent=false;}
cms_contact_result($sent?'delivered':'queued',$sent?200:202,$back);
