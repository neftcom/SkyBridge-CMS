<?php
// SPDX-License-Identifier: MIT
if (($status??'')!=='admin'||!defined('DR')) {http_response_code(403);exit;}
require_once __DIR__.'/document-vision-archive.php';
header('Cache-Control: private, no-store');
$h='cms_h';$t=static fn($key)=>cms_h(cms_t($key));
$url='core.php?view=document_vision';$message='';$ticket=null;$result=null;$source='';$access=null;$pageNumber='1';
$savedId=null;$archive=null;$archiveList=['items'=>[],'more'=>false];$archiveMessage='';$archiveListError='';$offset=0;
$secure=HTTPS&&sps_admin_transport_allowed(HTTPS,$_SERVER)&&cms_current_origin()===cms_primary_origin();
$ownerGuard=static fn()=>HTTPS&&sps_is_admin($GLOBALS['Config'])&&cms_current_origin()===cms_primary_origin();
try {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        sps_admin_post();
        $prior=$_SESSION['document_vision_ticket']??null;
        unset($_SESSION['document_vision_ticket']); // one-shot, even on failure
        if (!$secure||!$ownerGuard()) throw new DomainException('Secure owner required.');
        $db=cms_db();$actor=cms_owner_id($db)??0;$origin=cms_current_origin();
        $action=$_POST['action']??null;
        if (in_array($action,['prepare','recognize'],true)) $access=cms_document_vision_current_access();
        if ($action==='prepare') {
            $source=is_string($_POST['source']??null)?$_POST['source']:'';
            $pageNumber=(string)cms_pdf_raster_page($_POST['page']??null);
            $ticket=cms_document_vision_prepare($db,$actor,$origin,cms_document_vision_address($source),$access,time(),(int)$pageNumber);
            $_SESSION['document_vision_ticket']=$ticket;
        } elseif ($action==='recognize') {
            $retain=$_POST['retain']??'0';
            if (!in_array($retain,['0','1'],true)) throw new InvalidArgumentException('Invalid retention choice.');
            $result=cms_document_vision_run($db,$actor,$origin,$prior,$_POST['token']??null,$_POST['consent']??null,
                'cms_document_vision_current_access',$ownerGuard);
            if ($retain==='1') {
                try {
                    if (!$ownerGuard()) { $result=null;throw new DomainException('Owner session changed.'); }
                    $saved=cms_document_vision_archive_save($db,$actor,$result,time());$savedId=$saved['id'];
                    $archiveMessage=cms_t('document_vision_saved');
                } catch(Throwable $e) {
                    // A storage failure is not a recognition failure or an invitation to retry the paid call.
                    $archiveMessage=cms_t('document_vision_save_error');
                    error_log('CMS: document recognition retention failed');
                }
            }
        } elseif ($action==='delete-result') {
            if (($_POST['confirm_delete']??null)!=='1') throw new DomainException('Confirm deletion.');
            cms_document_vision_archive_delete($db,$actor,$_POST['archive_id']??null);
            $archiveMessage=cms_t('document_vision_deleted');
        } elseif ($action!=='clear') throw new InvalidArgumentException('Unknown document page action.');
    } elseif (!array_key_exists('saved',$_GET)) $access=cms_document_vision_current_access();
} catch(CmsDocumentVisionAttemptUncertain) {
    http_response_code(409);$message=cms_t('document_vision_attempt_uncertain');
} catch(CmsDocumentRasterUnavailable) {
    http_response_code(422);$message=cms_t('document_vision_raster_missing');
} catch(Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException?422:($e instanceof DomainException?409:503));
    $message=cms_t('document_vision_error');
    // Do not log provider output, source paths, metadata or private prompts.
    if (!$e instanceof InvalidArgumentException&&!$e instanceof DomainException) error_log('CMS: document page recognition unavailable');
}
// The private archive is usable even if no AI connection is configured.
if ($secure&&$ownerGuard()) {
    try {
        $db=cms_db();$actor=cms_owner_id($db)??0;
        if (($_SERVER['REQUEST_METHOD']??'')==='GET'&&array_key_exists('saved',$_GET)) {
            $archive=cms_document_vision_archive_open($db,$actor,$_GET['saved']);
            $result=$archive['result'];$savedId=$_GET['saved'];
        }
        $offset=filter_var($_GET['archive_offset']??'0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>PHP_INT_MAX-25]]);
        if ($offset===false) $offset=0;
        $archiveList=cms_document_vision_archive_list($db,$actor,$offset);
    } catch(Throwable $e) {
        $archiveListError=cms_t('document_vision_archive_error');
    }
}
$ready=$secure&&$access!==null;
?>
<section class="content">
<h2><?=$t('document_vision')?></h2>
<p><?=$t('document_vision_help')?></p>
<p><?=$t('document_vision_pdf_help')?></p>
<p><a href="core.php?view=document_prepare"><?=$t('document_prepare')?></a></p>
<?php if($message!==''): ?><p role="alert"><?=$h($message)?></p><?php endif; ?>
<?php if(!$ready): ?><p><?=$t('document_vision_unavailable')?> <a href="core.php?view=ai_permissions"><?=$t('ai_permissions')?></a></p><?php endif; ?>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<label><?=$t('files')?> (PNG / JPEG / PDF)<input id="document-vision-source" name="source" value="<?=$h($source)?>" placeholder="/files/…" required></label>
<button type="button" data-file-field="document-vision-source"><?=$t('files')?></button>
<label><?=$t('document_vision_page_number')?> <input type="number" name="page" value="<?=$h($pageNumber)?>" min="1" max="2147483647" step="1" required></label>
<button name="action" value="prepare"<?=$ready?'':' disabled'?>><?=$t('admin_icon_preview')?></button></form>
</section>
<?php if($ticket!==null): $page=$ticket['source'];
$pdf=$page['mime']==='application/pdf';
$preview='/vid/media-preview.php?'.http_build_query($pdf?['document_page_preview'=>hash('sha256',$ticket['token'])]:['path'=>cms_media_url($page['address']),'file_version'=>$page['version'],'file_sha256'=>$page['sha256']],'','&',PHP_QUERY_RFC3986); ?>
<section class="content"><h3><?=$t('admin_icon_preview')?> · <?=$h($page['name'])?></h3>
<p>#<?=$h($page['version'])?> · <?=$h($ticket['width'])?> × <?=$h($ticket['height'])?> · <?=$h($pdf?$page['raster']['bytes']:$page['bytes'])?> B · <?=$h(sprintf(cms_t('document_import_page'),$page['page']))?></p>
<p><a href="<?=$h($preview)?>" target="_blank" rel="noopener noreferrer"><?=$t('admin_icon_preview')?></a></p>
<p><?=$h($ticket['access']['provider'])?> · <?=$h($ticket['access']['model'])?></p>
<form method="post" action="<?=$h($url)?>" class="core-field-form"><?=sps_admin_csrf_input()?>
<input type="hidden" name="token" value="<?=$h($ticket['token'])?>">
<label><input type="checkbox" name="consent" value="1" required> <?=$t($pdf?'document_vision_pdf_consent':'document_vision_consent')?></label>
<label><input type="checkbox" name="retain" value="1"> <?=$t('document_vision_retain')?></label>
<button name="action" value="recognize"><?=$t('document_vision_run')?></button></form>
<form method="post" action="<?=$h($url)?>"><?=sps_admin_csrf_input()?> <button name="action" value="clear"><?=$t('editor_cancel')?></button></form></section><?php endif; ?>
<?php if($archiveMessage!==''): ?><section class="content"><p role="status"><?=$h($archiveMessage)?></p></section><?php endif; ?>
<?php if($result!==null): require __DIR__.'/document-vision-result.php'; endif; ?>
<?php if($secure&&$ownerGuard()): ?>
<section class="content"><h3><?=$t('document_vision_archive')?></h3>
<p><?=$t('document_vision_archive_help')?></p>
<?php if($archiveListError!==''): ?><p role="alert"><?=$h($archiveListError)?></p><?php endif; ?>
<?php if(!$archiveList['items']): ?><p><?=$t('empty')?></p><?php else: ?>
<div class="table-scroll"><table class="tables"><thead><tr><th><?=$t('material_date')?></th><th><?=$t('document_vision_archive')?></th></tr></thead><tbody>
<?php foreach($archiveList['items'] as $item): ?><tr><td><?=$h(gmdate('Y-m-d H:i:s',$item['retained_at']))?> UTC</td>
<td><a href="<?=$h($url.'&saved='.$item['id'])?>"><?=$h($item['name']!==''?$item['name']:substr($item['id'],0,12))?></a> · <?=$h(substr($item['id'],0,12))?><?php if($item['model']!==''): ?> · <?=$h($item['model'])?><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<?php if($offset>0): ?><a href="<?=$h($url.'&archive_offset='.max(0,$offset-25))?>"><?=$t('previous')?></a><?php endif; ?>
<?php if($archiveList['more']): ?><a href="<?=$h($url.'&archive_offset='.($offset+25))?>"><?=$t('next')?></a><?php endif; ?>
</section><?php endif; ?>
