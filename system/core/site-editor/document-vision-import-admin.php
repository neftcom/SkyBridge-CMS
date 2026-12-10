<?php
// SPDX-License-Identifier: MIT
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/document-vision-import.php';
header('Cache-Control: private, no-store');
$h='cms_h';$t=static fn($k)=>cms_h(cms_t($k));
$preview=null;$ticket=null;$notice='';$created=null;$retained=null;$types=[];$id='';$selected='';$locale=cms_locale();
try {
    if (!HTTPS||!sps_admin_transport_allowed(HTTPS,$_SERVER)||!sps_is_admin($Config)||cms_current_origin()!==cms_primary_origin())
        throw new DomainException('Secure owner required.');
    $id=cms_content_import_hash($_GET['vision']??null);$db=cms_db();$actor=cms_owner_id($db)??0;$origin=cms_current_origin();
    $post=($_SERVER['REQUEST_METHOD']??'')==='POST';
    if ($post) {
        sps_admin_post();$prior=$_SESSION['document_vision_import_ticket']??null;
        unset($_SESSION['document_vision_import_ticket']);
        if (($_POST['action']??null)==='create') {
            $created=cms_document_vision_import_confirm($db,$actor,$origin,$prior,$id,$_POST['token']??null,$_POST['reviewed']??null,time());
            if ($created['created']) {
                header('Location: core.php?'.http_build_query(['view'=>'content_records','ctype'=>$created['type_key'],'entry_id'=>$created['entry_id'],'saved'=>1],'','&',PHP_QUERY_RFC3986),true,303);exit;
            }
            $notice=cms_t('document_import_existing');
        } elseif (($_POST['action']??null)!=='preview') throw new InvalidArgumentException('Unknown recognition import action.');
    }
    $retained=cms_document_vision_archive_open($db,$actor,$id);$types=cms_content_types($db,true);
    $selected=array_key_first($types)??'';
    if ($post&&($_POST['action']??null)==='preview') {
        $selected=cms_content_key($_POST['type_key']??null);$locale=cms_language($_POST['locale']??null);
        $preview=cms_document_vision_import_preview($db,$actor,$id,$selected,$locale);
        $ticket=cms_document_vision_import_ticket($preview,$actor,$origin,time());
        $_SESSION['document_vision_import_ticket']=$ticket;
    }
} catch(Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException?422:409);$notice=cms_t('document_vision_import_error');
    if (!$e instanceof InvalidArgumentException&&!$e instanceof DomainException) error_log('CMS: reviewed recognition import unavailable');
}
$url='core.php?view=document_import&vision='.$id;
?>
<section class="content"><h2><?=$t('document_vision_import')?></h2>
<p><?=$t('document_vision_import_help')?></p>
<p><a href="<?=$h('core.php?view=document_vision'.($retained?'&saved='.$id:''))?>"><?=$t('document_vision_archive')?></a></p>
<?php if($notice!==''): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<?php if($created): ?><p><a href="<?=$h('core.php?'.http_build_query(['view'=>'content_records','ctype'=>$created['type_key'],'entry_id'=>$created['entry_id']],'','&',PHP_QUERY_RFC3986))?>"><?=$t('edit')?></a></p><?php endif; ?>
<?php if($retained&&$types): ?><p><?=$h($retained['result']['source']['name'])?> · #<?=$h($retained['result']['source']['version'])?> · <?=$h(sprintf(cms_t('document_import_page'),$retained['result']['source']['page']))?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<label><?=$t('content_types')?><select name="type_key" required><?php foreach($types as $key=>$type): ?><option value="<?=$h($key)?>" <?=$selected===$key?'selected':''?>><?=$h(cms_content_type_title($type))?></option><?php endforeach; ?></select></label>
<label><?=$t('language')?><select name="locale"><?php foreach(cms_languages() as $key=>$name): ?><option value="<?=$h($key)?>" <?=$locale===$key?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label>
<button name="action" value="preview"><?=$t('admin_icon_preview')?></button></form><?php endif; ?>
</section>
<?php if($preview!==null&&$ticket!==null):
$result=$preview['result'];$savedId=null;$archive=null;require __DIR__.'/document-vision-result.php'; ?>
<section class="content"><h3><?=$t('content_draft')?> · <?=$h($preview['input']['title'])?></h3>
<p><?=$h(cms_content_type_title($types[$selected]))?> · <?=$h($preview['input']['locale'])?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="token" value="<?=$h($ticket['token'])?>">
<label><input type="checkbox" name="reviewed" value="1" required> <?=$t('document_vision_import_review')?></label>
<button name="action" value="create"><?=$t('content_draft')?></button></form></section><?php endif; ?>
