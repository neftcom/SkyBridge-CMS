<?php
require_once __DIR__.'/core/module-store.php';
require_once __DIR__.'/editor-revision.php';
require_once __DIR__.'/content-visibility.php';
require_once __DIR__.'/storage-atomic.php';
require_once __DIR__.'/admin-row-mutations.php';

// Hold a shared lock while an edit form reads its metadata, body and revision.
function sps_admin_content_read($module,$act) {
    if (!in_array($act,['index','editor'],true) || !in_array($module,['newstape','jobs','scientific','events','advantages','documents','gratitude'],true)) return null;
    try {return sps_storage_lock(sps_module_data($module).'/write.lock',false);}
    catch (RuntimeException $error) {http_response_code(503);exit('Раздел временно недоступен.');}
}

// All eight legacy content modules enter here before executing a write.
function sps_admin_content_write($module,$act) {
    if (!in_array($module,['newstape','scientific','jobs','events','documents','advantages','gratitude'],true)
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
    if ($act==='edblock' && in_array($module,['advantages','documents','gratitude','experts'],true)) {
        try {
            $token=$module==='experts'?'profile_revision':'content_revision';
            sps_editor_revision_require(sps_editor_card_revision($module,$_POST['id'] ?? null),$_POST[$token] ?? null);
        } catch (RuntimeException $error) {http_response_code(409);exit(htmlspecialchars($error->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));}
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

function sps_content_simple_save(string $module,?string $id,array $fields,$visibility=null,?array $catalogPost=null): string {
    $oldId=$id;
    if (!in_array($module,['advantages','gratitude'],true)) throw new InvalidArgumentException('Неизвестный раздел.');
    $path=sps_module_data($module).'/list.dat';[$before,$rows]=sps_content_index_read($path);
    if (count($fields)!==($module==='advantages'?2:3) || !is_string($fields[0] ?? null) || trim($fields[0])==='')
        throw new InvalidArgumentException('Укажите название карточки.');
    foreach ($fields as $field) if (!is_string($field) || preg_match('/[\r\n\x00^]/',$field)) throw new InvalidArgumentException('Проверьте поля карточки.');
    $position=false;$used=[];
    foreach ($rows as $i=>$line) {
        $key=explode('^',$line,2)[0];$used[$key]=true;if ($id!==null && $key===$id) $position=$i;
    }
    if ($id===null) {
        $id=(string)time();
        while (isset($used[$id])) $id=(string)((int)$id+1);
        $tail=$module==='advantages' && sps_content_visibility_marker($module,[],$visibility)==='hidden'?['hidden','']:[''];
        $rows[]=implode('^',array_merge([$id],$fields,$tail));
    } else {
        if (!System::validPath($id) || $position===false) throw new RuntimeException('Карточка больше недоступна.');
        $tail=$module==='advantages' && sps_content_visibility_marker($module,explode('^',$rows[$position]),$visibility)==='hidden'?['hidden','']:[''];
        $rows[$position]=implode('^',array_merge([$id],$fields,$tail));
    }
    require_once __DIR__.'/core/catalogs.php';
    sps_storage_write_batch([$path=>sps_content_index_bytes($rows)],[$path=>$before],cms_catalog_change($module,$oldId,$id,$catalogPost));
    return $id;
}

function sps_content_document_save(?string $id,string $name,string $link,string $content,$visibility=null,?array $catalogPost=null): string {
    $oldId=$id;$group='';
    if ($name==='') throw new InvalidArgumentException('Проверьте название документа.');
    foreach ([$name,$link] as $value) if (preg_match('/[\r\n^]/',$value))
        throw new InvalidArgumentException('Недопустимый разделитель в карточке документа.');
    require_once __DIR__.'/storage-atomic.php';
    $dir=sps_module_data('documents');$index=$dir.'/list.dat';
    [$before,$rows]=sps_content_index_read($index);
    $position=false;$used=[];
    foreach ($rows as $i=>$line) {
        $key=explode('^',$line,2)[0];$used[$key]=true;
        if ($id!==null && $key===$id) $position=$i;
    }
    if ($id===null) {
        $id=(string)time();
        while (isset($used[$id]) || cms_record_exists($dir.'/txt-'.$id.'.dat')) $id=(string)((int)$id+1);
        $position=count($rows);
    } elseif (!System::validPath($id) || $position===false) throw new RuntimeException('Документ больше недоступен.');
    $body=$dir.'/txt-'.$id.'.dat';
    if (is_link($body)) throw new RuntimeException('Недопустимый файл документа.');
    $old=cms_record_is_file($body)?cms_record_contents($body):null;
    if ($old===false) throw new RuntimeException('Не удалось прочитать документ.');
    $marker=sps_content_visibility_marker('documents',isset($rows[$position])?explode('^',$rows[$position]):[],$visibility);
    $rows[$position]=implode('^',$marker==='hidden'?[$id,$name,$link,$group,'hidden','']:[$id,$name,$link,$group,'']);
    require_once __DIR__.'/core/catalogs.php';
    sps_storage_write_batch([$body=>$content,$index=>sps_content_index_bytes($rows)],[$body=>$old,$index=>$before],cms_catalog_change('documents',$oldId,$id,$catalogPost));
    return $id;
}
