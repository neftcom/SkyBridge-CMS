<?php
require_once dirname(__DIR__,2).'/system/core/module-store.php';
require_once dirname(__DIR__,2).'/system/core/site-editor/history.php';
require_once __DIR__.'/record.php';

// Read and write use the existing section lock, shared by edit, history and delete.
function sps_event_history_current($id): array {
    if (!System::validPath($id)) throw new RuntimeException('Событие не найдено.');
    $dir=sps_module_data('events');
    [, $lines]=sps_content_index_read($dir.'/list.dat',true);
    if (!in_array($id,$lines,true)) throw new RuntimeException('Событие не найдено.');
    $raw=sps_editor_revision_file($dir.'/cfg_'.$id.'.dat');
    [$row,$lineage]=sps_event_history_split($raw);
    $article=sps_article_empty(sps_editor_revision_file($dir.'/content_'.$id.'.dat'));
    $history=$lineage===null?null:sps_history_path('events',$lineage);
    $revision=sps_editor_publication_revision('events',$id);
    $edit='module.php?module=events&act=editor&id='.rawurlencode($id);
    return compact('dir','row','article','history','revision','lines','edit','lineage');
}
function sps_event_save($previous,$id,string $record,string $content,$pagesLock=null,?array $catalogPost=null): void {
    if (!System::validPath($id) || ($previous!==null && !System::validPath($previous)))
        throw new InvalidArgumentException('Некорректный идентификатор события.');
    [$record,$reserved]=sps_event_history_split($record);
    if ($reserved!==null) throw new InvalidArgumentException('Связь с историей назначается сервером.');
    $dir=sps_module_data('events');$index=$dir.'/list.dat';
    [$indexBytes,$rows]=sps_content_index_read($index,true);
    $pos=array_search($previous,$rows,true);
    if (($previous!==null && $pos===false) || ($previous!==$id && in_array($id,$rows,true)))
        throw new RuntimeException('Список событий изменился. Откройте его заново.');
    $cfg=$dir.'/cfg_'.$id.'.dat';$body=$dir.'/content_'.$id.'.dat';
    $oldRow=null;$oldBody=null;$lineage=null;$oldCfg=null;
    if ($previous!==null) {
        $oldCfg=sps_editor_revision_file($dir.'/cfg_'.$previous.'.dat');
        [$oldRow,$lineage]=sps_event_history_split($oldCfg);
        $oldBody=sps_editor_revision_file($dir.'/content_'.$previous.'.dat');
    }
    if ($previous!==$id && (cms_record_exists($cfg) || is_link($cfg) || cms_record_exists($body) || is_link($body)))
        throw new RuntimeException('Целевой адрес события уже занят файлом.');
    if ($content!==$oldBody) {
        require_once dirname(__DIR__,2).'/system/editor-html.php';
        sps_editor_html_validate($content);
    }
    $changed=$previous===null || $oldBody!==$content
        || sps_event_record_comparable($oldRow)!==sps_event_record_comparable($record);
    if (!$changed && $previous===$id && !isset($catalogPost['catalog_revision'])) return;
    $lineage ??= bin2hex(random_bytes(16));$snapshot=null;
    $locks=[];
    try {
        $relinks=[];$prior=[];
        if ($previous!==null && $previous!==$id) {
            [$relinks,$prior]=sps_history_publication_relinks('events',$previous,$id,$locks,$resolve,$pagesLock);
            $content=sps_relink_html($content,$resolve);
            $changed=$changed || $content!==$oldBody;
        }
        if ($previous!==null && $changed)
            $snapshot=sps_history_snapshot('events',$lineage,$oldRow,sps_article_empty($oldBody));
        $record=sps_event_history_attach($changed?sps_event_record_stamp($record,time()):$oldRow,$lineage);
        $files=[$cfg=>$record,$body=>$content];
        $expected=[$cfg=>$previous===$id?$oldCfg:null,$body=>$previous===$id?$oldBody:null];
        if ($previous!==$id) {
            if ($previous===null) $rows[]=$id;else $rows[$pos]=$id;
            $files[$index]=sps_content_index_bytes($rows);$expected[$index]=$indexBytes;
        }
        require_once dirname(__DIR__,2).'/system/core/catalogs.php';
        sps_history_install($files+$relinks,$expected+$prior,$snapshot,cms_catalog_change('events',$previous,$id,$catalogPost));
        if ($previous!==null && $previous!==$id) foreach (['cfg_','content_'] as $prefix) {
            $path=$dir.'/'.$prefix.$previous.'.dat';
            if (cms_record_is_file($path) && !@cms_record_unlink($path)) error_log('SPS: deferred cleanup of renamed event');
        }
    } finally {foreach (array_reverse($locks) as $lock) fclose($lock);}
}
