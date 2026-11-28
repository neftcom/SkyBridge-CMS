<?php
require_once __DIR__.'/core/module-store.php';
require_once __DIR__.'/editor-revision.php';
require_once __DIR__.'/content-visibility.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/admin-row-mutations.php';

// Hold a shared lock while an edit form reads its metadata, body and revision.
function sps_admin_content_read($module,$act) {
    if (!in_array($act,['index','editor'],true) || !in_array($module,['newstape','jobs','scientific','events'],true)) return null;
    try {return sps_storage_lock(sps_module_data($module).'/write.lock',false);}
    catch (RuntimeException $error) {http_response_code(503);exit('Раздел временно недоступен.');}
}

// The remaining publication adapters enter here before executing a write.
function sps_admin_content_write($module,$act) {
    if (!in_array($module,['newstape','scientific','jobs','events'],true)
        || !in_array($act,['dell','up_link','down_link','addblock','edblock','addsettings','addcfg','visibility'],true)) return;
    sps_admin_post();
    $dir=sps_module_data($module);
    $pagesLock=null;
    try {
        // Cross-section publication renames must take the pages lock first,
        // before taking the normal section lock used for all editor writes.
        $keys=['newstape'=>'id_news','jobs'=>'id_jobs','scientific'=>'id_development','events'=>'id_event'];
        if ($act==='edblock' && isset($keys[$module])) {
            $from=$_POST[$module==='events'?'nom_file':'id_old'] ?? null;
            $to=$_POST[$keys[$module]] ?? null;
            if (System::validPath($from) && System::validPath($to) && $from!==$to)
                $pagesLock=sps_storage_lock(sps_data_path('pages/write.lock'),true);
        }
        $lock=sps_storage_lock($dir.'/write.lock',true);
    } catch (RuntimeException $error) {
        if (is_resource($pagesLock)) fclose($pagesLock);
        http_response_code(503);exit('Не удалось открыть раздел для записи.');
    }
    if ($act==='edblock' && in_array($module,['newstape','jobs','scientific','events'],true)) {
        try {
            $id=$_POST[$module==='events'?'nom_file':'id_old'] ?? null;
            sps_editor_revision_require(sps_editor_publication_revision($module,$id),$_POST['publication_revision'] ?? null);
        } catch (RuntimeException $error) {
            http_response_code(409);
            exit(htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
        }
    }
    if (!in_array($act,['dell','up_link','down_link','visibility'],true)) return ['lock'=>$lock,'pages_lock'=>$pagesLock];
    try {
        sps_admin_row_apply($module,$dir,$act,$_POST);
    } catch (InvalidArgumentException|RuntimeException $error) {
        http_response_code($error instanceof InvalidArgumentException?422:409);
        exit(htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
    } finally {fclose($lock);}
    header('Location: module.php?module='.$module,true,303);exit;
}

