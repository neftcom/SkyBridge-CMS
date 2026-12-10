<?php
// SPDX-License-Identifier: MIT
if (($status??'')!=='admin') {http_response_code(403);exit;}
if (array_key_exists('vision',$_GET)) {require __DIR__.'/site-editor/document-vision-import-admin.php';return;}
require_once __DIR__.'/document-import.php';
$h='cms_h';$tr='cms_t';$preview=null;$ticket=null;$notice='';$result=null;
$url='core.php?view=document_import';
$selected=is_string($_GET['ctype']??null)?$_GET['ctype']:'';
$source='';$locale=cms_locale();$types=[];
try {
    $db=cms_db();$actor=cms_owner_id($db);
    if (!$actor||!sps_is_admin($Config)||cms_current_origin()!==cms_primary_origin()) throw new DomainException('Document import denied.');
    $types=cms_content_types($db,true);
    if (!isset($types[$selected])) $selected=array_key_first($types)??'';
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        sps_admin_post();
        $prior=$_SESSION['document_import_ticket']??null;
        unset($_SESSION['document_import_ticket']); // one-shot, including failed attempts
        $action=$_POST['action']??null;
        if ($action==='preview') {
            $source=is_string($_POST['source']??null)?$_POST['source']:'';
            $selected=cms_content_key($_POST['type_key']??null);$locale=cms_language($_POST['locale']??null);
            $preview=cms_document_import_preview($db,$actor,cms_document_import_address($source),$selected,$locale,DR);
            $ticket=cms_document_import_ticket($preview,$actor,cms_current_origin(),time());
            $_SESSION['document_import_ticket']=$ticket;
        } elseif ($action==='create') {
            if (($_POST['reviewed']??null)!=='1'||!cms_document_import_ticket_valid($prior,$_POST['token']??null,$actor,cms_current_origin(),time()))
                throw new DomainException('Preview again.');
            $result=cms_document_import_confirm($db,$prior,$actor,DR);
            if (!$result['created']) {
                // Existing receipt is not a request to overwrite or republish.
                $notice=$tr('document_import_existing');
            } else {
                header('Location: core.php?'.http_build_query(['view'=>'content_records','ctype'=>$result['type_key'],'entry_id'=>$result['entry_id'],'saved'=>1],'','&',PHP_QUERY_RFC3986),true,303);exit;
            }
        } else throw new InvalidArgumentException('Unknown document import action.');
    }
} catch(CmsDocumentTextUnavailable $e) {
    http_response_code(422);$notice=$tr('document_import_no_text');
} catch(Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException?422:409);$notice=$tr('document_import_retry');
    if (!$e instanceof InvalidArgumentException&&!$e instanceof DomainException) error_log('CMS: document import unavailable');
}
?>
<section class="content">
<p><?=$h($tr('document_import_help'))?></p>
<p><a href="core.php?view=document_vision"><?=$h($tr('document_vision'))?></a></p>
<?php if($notice!==''): ?><p role="status"><?=$h($notice)?></p><?php endif; ?>
<?php if($result): ?><p><a href="<?=$h('core.php?'.http_build_query(['view'=>'content_records','ctype'=>$result['type_key'],'entry_id'=>$result['entry_id']],'','&',PHP_QUERY_RFC3986))?>"><?=$h($tr('edit'))?></a></p><?php endif; ?>
<?php if($types): ?>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="action" value="preview">
<label><?=$h($tr('files'))?> (TXT / PDF)<input id="document-import-source" name="source" value="<?=$h($source)?>" placeholder="/files/…" required></label>
<button type="button" data-file-field="document-import-source"><?=$h($tr('files'))?></button>
<label><?=$h($tr('content_types'))?><select name="type_key" required><?php foreach($types as $key=>$type): ?><option value="<?=$h($key)?>" <?=$selected===$key?'selected':''?>><?=$h(cms_content_type_title($type))?></option><?php endforeach; ?></select></label>
<label><?=$h($tr('language'))?><select name="locale"><?php foreach(cms_languages() as $key=>$name): ?><option value="<?=$h($key)?>" <?=$locale===$key?'selected':''?>><?=$h($name)?></option><?php endforeach; ?></select></label>
<button type="submit"><?=$h($tr('admin_icon_preview'))?></button></form>
<?php else: ?><p><?=$h($tr('empty'))?></p><?php endif; ?>
</section>
<?php if($preview!==null&&$ticket!==null): ?><section class="content">
<h3><?=$h($tr('admin_icon_preview'))?> · <?=$h($preview['input']['title'])?></h3>
<p><?=$h(cms_content_type_title($types[$selected]))?> · <?=$h($preview['input']['locale'])?></p>
<?php
$display=$preview['input']['paragraphs'];
$methodLabel=match($preview['method']) {
    'pdf-layout-text'=>'PDF · '.$tr('document_import_pdf_layout'),
    'pdf-index-text'=>'PDF · '.$tr('document_import_pdf_index'),
    default=>'TXT'
};
if (isset($preview['document'])) {
    $stats=cms_document_structure_summary($preview['document']);$display=[];
    foreach($preview['document']['pages'] as $page) {
        $display[]=sprintf($tr('document_import_page'),$page['number'])."\n".implode("\n\n",array_column($page['blocks'],'text'));
    }
}
?>
<p><?=$h($methodLabel)?> · #<?=$h($preview['version'])?></p>
<?php if(isset($stats)): ?><p><?=$h($tr('pages'))?>: <?=$h($stats['pages'])?></p>
<?php if($stats['empty_pages']): ?><p role="status"><?=$h(sprintf($tr('document_import_empty_pages'),implode(', ',$stats['empty_pages'])))?></p><?php endif; ?><?php endif; ?>
<label><?=$h($tr('content_draft'))?><textarea rows="16" readonly><?= $h(implode("\n\n",$display)) ?></textarea></label>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<?=cms_field_hidden(['action'=>'create','token'=>$ticket['token']])?>
<label><input type="checkbox" name="reviewed" value="1" required><?=$h($tr('document_import_review'))?></label>
<button type="submit"><?=$h($tr('content_draft'))?></button></form></section><?php endif; ?>
