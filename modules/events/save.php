<?php
require_once dirname(__DIR__,2).'/system/storage-atomic.php';

// The module dispatcher serializes event edits. Publish the index after both files.
function sps_event_save($previous,$id,$record,$content) {
    require_once dirname(__DIR__,2).'/system/editor-html.php';
    $old=$previous!==null && System::validPath($previous)?@file_get_contents(sps_module_data('events').'/content_'.$previous.'.dat'):null;
    if ($content!==$old) sps_editor_html_validate($content);
    $dir=sps_data_root().'/modules/events/';
    $index=$dir.'list.dat';
    $rows=file($index,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);
    if ($rows===false) throw new RuntimeException('Не удалось прочитать список событий.');
    $pos=array_search($previous,$rows,true);
    if (($previous!==null && $pos===false) || ($id!==$previous && in_array($id,$rows,true)))
        throw new RuntimeException('Список событий изменился. Откройте его заново.');
    $files=[$dir.'cfg_'.$id.'.dat'=>$record,$dir.'content_'.$id.'.dat'=>$content];
    $before=[];
    try {
        foreach ($files as $path=>$value) {
            $before[$path]=is_file($path)?file_get_contents($path):null;
            if ($before[$path]===false) throw new RuntimeException('Не удалось прочитать событие.');
            sps_storage_atomic($path,$value);
        }
        if ($previous!==$id) {
            if ($previous===null) $rows[]=$id;else $rows[$pos]=$id;
            sps_storage_atomic($index,implode("\n",$rows)."\n");
        }
    } catch (Throwable $e) {
        foreach ($before as $path=>$value) {
            if (is_string($value)) sps_storage_atomic($path,$value);
            elseif ($value===null && is_file($path)) unlink($path);
        }
        throw $e;
    }
    if ($previous!==null && $previous!==$id) {
        foreach (['cfg_','content_'] as $prefix) if (is_file($dir.$prefix.$previous.'.dat')) unlink($dir.$prefix.$previous.'.dat');
    }
}
