<?php
require_once __DIR__.'/editor-revision.php';
require_once __DIR__.'/content-visibility.php';
require_once __DIR__.'/storage-atomic.php';

// Hold a shared lock while an edit form reads its metadata, body and revision.
function sps_admin_content_read($module,$act) {
    if (!in_array($act,['index','editor'],true) || !in_array($module,['newstape','jobs','scientific','events','advantages','documents','experts','gratitude'],true)) return null;
    try {return sps_storage_lock(sps_module_data($module).'/write.lock',false);}
    catch (RuntimeException $error) {http_response_code(503);exit('Раздел временно недоступен.');}
}

// All eight legacy content modules enter here before executing a write.
function sps_admin_content_write($module,$act) {
    if (!in_array($module,['newstape','scientific','jobs','events','experts','documents','advantages','gratitude'],true)
        || !in_array($act,['dell','up_link','down_link','addblock','edblock','addsettings','addcfg','visibility'],true)) return;
    sps_admin_post();
    $dir=sps_module_data($module);
    try {$lock=sps_storage_lock($dir.'/write.lock',true);}
    catch (RuntimeException $error) {http_response_code(503);exit('Не удалось открыть раздел для записи.');}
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
    if (!in_array($act,['dell','up_link','down_link','visibility'],true)) return ['lock'=>$lock];
    $position=filter_var($_POST['row'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    $rows=file($dir.'/list.dat',FILE_IGNORE_NEW_LINES);
    if ($position===false || !isset($rows[$position]) || !is_string($_POST['revision'] ?? null)
        || !hash_equals(hash('sha256',$rows[$position]),$_POST['revision'])) {
        http_response_code(409); exit('Список изменился. Обновите страницу раздела.');
    }
    if ($act==='visibility') {
        if (sps_content_visibility_column($module)===null) {http_response_code(403);exit('Действие недоступно.');}
        try {
            $fields=explode('^',$rows[$position]);
            $rows[$position]=implode('^',sps_content_row_set_visibility($module,$fields,$_POST['content_visibility'] ?? null));
            sps_content_index_write($dir.'/list.dat',$rows);
        } catch (InvalidArgumentException $error) {http_response_code(422);exit('Некорректная видимость материала.');}
        header('Location: module.php?module='.$module,true,303);exit;
    }
    if ($act!=='dell') {
        $reverse=in_array($module,['newstape','scientific','jobs','events'],true);
        $next=$position+(($act==='up_link')===$reverse ? 1 : -1);
        if (isset($rows[$next])) {
            [$rows[$position],$rows[$next]]=[$rows[$next],$rows[$position]];
            require_once DR.'/modules/site-editor/article.php';
            sps_article_atomic($dir.'/list.dat',implode("\n",$rows)."\n");
        }
        header('Location: module.php?module='.$module,true,303);exit;
    }
    $id=explode('^',$rows[$position],2)[0];
    if (!System::validPath($id)) {http_response_code(400);exit('Некорректный ID записи.');}
    // Remove the index entry first; readers never see an index pointing at a deleted body.
    // The same lock is held for every module. A failed cleanup leaves an unreachable body,
    // not a published record with a missing body.
    unset($rows[$position]);
    require_once __DIR__.'/storage-atomic.php';
    sps_storage_atomic($dir.'/list.dat',$rows?implode("\n",$rows)."\n":'');
    $files=match($module) {
        'newstape','scientific','jobs','documents'=>['txt-'.$id.'.dat'],
        'events'=>['cfg_'.$id.'.dat','content_'.$id.'.dat'],
        'experts'=>['cfg-'.$id.'.dat','prev-'.$id.'.dat'],
        default=>[]
    };
    foreach ($files as $name) {
        $file=$dir.'/'.$name;
        if ((is_file($file) || is_link($file)) && !@unlink($file)) error_log('SPS: deferred cleanup of removed record in '.$module);
    }
    header('Location: module.php?module='.$module,true,303);exit;
}

// Write a complete line index rather than exposing a truncated list to readers.
function sps_content_index_bytes(array $rows): string {
    foreach ($rows as &$row) {
        if (!is_string($row)) throw new InvalidArgumentException('Некорректная запись.');
        $row=rtrim($row,"\r\n");
        if (str_contains($row,"\n") || str_contains($row,"\r")) throw new InvalidArgumentException('Недопустимый перенос строки.');
    }
    unset($row);
    return $rows?implode("\n",$rows)."\n":'';
}
function sps_content_index_write(string $path,array $rows): void {
    $parent=realpath(dirname($path));
    if ($parent!==dirname($path) || !str_starts_with($parent,sps_data_root().'/'))
        throw new RuntimeException('Недопустимый каталог индекса.');
    sps_storage_atomic($path,sps_content_index_bytes($rows));
}
function sps_content_index_read(string $path): array {
    $bytes=sps_editor_revision_file($path);$rows=[];
    if ($bytes==='') return [$bytes,$rows];
    $rows=explode("\n",rtrim($bytes,"\n"));
    $used=[];
    foreach ($rows as &$row) {
        $row=rtrim($row,"\r");$id=explode('^',$row,2)[0];
        if (!System::validPath($id) || isset($used[$id])) throw new RuntimeException('Поврежден список карточек.');
        $used[$id]=true;
    }
    unset($row);return [$bytes,$rows];
}
function sps_content_simple_save(string $module,?string $id,array $fields,$visibility=null): string {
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
    sps_storage_write_batch([$path=>sps_content_index_bytes($rows)],[$path=>$before]);
    return $id;
}

function sps_content_document_save(?string $id,string $name,string $link,string $group,string $content,$visibility=null): string {
    if ($name==='' || !in_array($group,['company','council','laboratory','expertise'],true))
        throw new InvalidArgumentException('Проверьте название и раздел документа.');
    foreach ([$name,$link,$group] as $value) if (preg_match('/[\r\n^]/',$value))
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
        while (isset($used[$id]) || file_exists($dir.'/txt-'.$id.'.dat')) $id=(string)((int)$id+1);
        $position=count($rows);
    } elseif (!System::validPath($id) || $position===false) throw new RuntimeException('Документ больше недоступен.');
    $body=$dir.'/txt-'.$id.'.dat';
    if (is_link($body)) throw new RuntimeException('Недопустимый файл документа.');
    $old=is_file($body)?file_get_contents($body):null;
    if ($old===false) throw new RuntimeException('Не удалось прочитать документ.');
    $marker=sps_content_visibility_marker('documents',isset($rows[$position])?explode('^',$rows[$position]):[],$visibility);
    $rows[$position]=implode('^',$marker==='hidden'?[$id,$name,$link,$group,'hidden','']:[$id,$name,$link,$group,'']);
    sps_storage_write_batch([$body=>$content,$index=>sps_content_index_bytes($rows)],[$body=>$old,$index=>$before]);
    return $id;
}
