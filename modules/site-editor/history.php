<?php
require_once __DIR__.'/article.php';
// Each article carries its own lineage so changing its URL keeps the versions together.
function sps_history_time_column($kind) {
    return ['page'=>6,'jobs'=>6,'scientific'=>8,'newstape'=>9][$kind];
}
function sps_history_columns($kind,$row) {
    $fields=explode($kind==='page'?'<||>':'^',$row);
    unset($fields[sps_history_time_column($kind)]);
    if ($kind==='page') {
        $fields[7]=$fields[7] ?? 'def/template';$fields[8]=$fields[8] ?? '1';
    } else {
        unset($fields[0]);
        if ($kind==='newstape') unset($fields[14],$fields[15]);
    }
    return array_filter($fields,static fn($value)=>$value!=='');
}
function sps_history_path($kind,$lineage) {
    if (!in_array($kind,['newstape','jobs','scientific','page'],true) || !is_string($lineage)
        || !preg_match('/^[a-f0-9]{32}$/D',$lineage)) throw new RuntimeException('Не удалось открыть историю материала.');
    return sps_data_root().'/history/'.$kind.'/'.$lineage;
}
function sps_history_versions($dir) {
    $files=glob($dir.'/*.dat') ?: [];
    rsort($files,SORT_STRING);
    return $files;
}
function sps_history_prepare($kind,$oldRow,$newRow,$previous,$bytes,&$snapshot) {
    $record=sps_article_decode($bytes);
    $lineage=$previous['history_id'] ?? null;
    $version=$previous['history_version'] ?? null;
    unset($previous['history_id'],$previous['history_version'],$record['history_id'],$record['history_version']);
    if ($previous===$record && sps_history_columns($kind,$oldRow)===sps_history_columns($kind,$newRow)) {
        if ($lineage===null) return $bytes;
    } else {
        $lineage ??= bin2hex(random_bytes(16));
        $dir=sps_history_path($kind,$lineage);
        if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Не удалось создать историю материала.');
        $version=(new DateTimeImmutable())->format('Ymd-His-u').'-'.bin2hex(random_bytes(4));
        $snapshot=$dir.'/'.$version.'.dat';
        sps_article_atomic($snapshot,sps_article_bytes(['saved'=>time(),'row'=>$oldRow,'article'=>$previous]));
    }
    $record['history_id']=$lineage;$record['history_version']=$version;
    return sps_article_bytes($record);
}
// Install the body and its index together while the caller holds the section lock.
function sps_history_write_pair($body,$bytes,$index,$indexBytes,$before,$snapshot) {
    try {
        sps_article_atomic($body,$bytes);
        try {sps_article_atomic($index,$indexBytes);}
        catch (Throwable $e) {
            if ($before===null) unlink($body); else sps_article_atomic($body,$before);
            throw $e;
        }
    } catch (Throwable $e) {
        if ($snapshot && is_file($snapshot)) unlink($snapshot);
        throw $e;
    }
    if ($snapshot) foreach (array_slice(sps_history_versions(dirname($snapshot)),20) as $old) unlink($old);
}
function sps_history_lock($dir,$exclusive=true) {
    $lock=fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,$exclusive?LOCK_EX:LOCK_SH)) throw new RuntimeException('Раздел временно недоступен.');
    return $lock;
}
function sps_history_page_write($id,$row,$bytes) {
    $dir=sps_data_root().'/pages';$body=$dir.'/page_'.$id.'.dat';$cfg=$dir.'/cfg_'.$id.'.dat';
    $before=Page::exists($id)?file_get_contents($body):null;
    $snapshot=null;
    if ($before!==null) $bytes=sps_history_prepare('page',file_get_contents($cfg),$row,sps_article_decode($before),$bytes,$snapshot);
    sps_history_write_pair($body,$bytes,$cfg,$row,$before,$snapshot);
}
function sps_history_current($kind,$id) {
    if (!in_array($kind,['newstape','scientific','jobs','page'],true) || !System::validPath($id)) throw new RuntimeException('Материал не найден.');
    if ($kind==='page') {
        if (!Page::exists($id)) throw new RuntimeException('Страница не найдена.');
        $dir=sps_data_root().'/pages';$row=file_get_contents($dir.'/cfg_'.$id.'.dat');
        $body=$dir.'/page_'.$id.'.dat';$edit='editor.php?page='.rawurlencode($id);$lines=[];
    } else {
        $dir=sps_data_root().'/modules/'.$kind;$lines=file($dir.'/list.dat',FILE_IGNORE_NEW_LINES);
        $pos=array_search($id,array_map(static fn($s)=>explode('^',$s,2)[0],$lines),true);
        if ($pos===false) throw new RuntimeException('Публикация не найдена.');
        $row=$lines[$pos];$body=$dir.'/txt-'.$id.'.dat';$edit='module.php?module='.$kind.'&act=editor&str='.$pos;
    }
    $article=sps_article_read($body);
    $history=isset($article['history_id'])?sps_history_path($kind,$article['history_id']):null;
    $revision=hash('sha256',sps_article_bytes([$row,$article]));
    return compact('dir','row','article','history','revision','lines','edit');
}
function sps_history_load($current,$version) {
    if (!$current['history'] || !is_string($version) || !preg_match('/^\d{8}-\d{6}-\d{6}-[0-9a-f]{8}$/D',$version))
        throw new RuntimeException('Версия не найдена.');
    $file=$current['history'].'/'.$version.'.dat';
    if (!is_file($file)) throw new RuntimeException('Версия уже недоступна.');
    return json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
}
function sps_history_restore($kind,$id,$current,$version,$revision) {
    if (!is_string($revision) || !hash_equals($current['revision'],$revision)) throw new RuntimeException('Материал уже изменен. Обновите историю перед восстановлением.');
    $saved=sps_history_load($current,$version);
    $fields=explode($kind==='page'?'<||>':'^',$saved['row']);
    $fields[sps_history_time_column($kind)]=(string)time();
    $bytes=sps_article_bytes($saved['article']);
    if ($kind==='page') {
        sps_history_page_write($id,implode('<||>',$fields),$bytes);
    } else {
        $fields[0]=$id;
        if ($kind==='newstape') {
            $live=explode('^',$current['row']);$fields=array_pad($fields,16,'');
            $fields[14]=$live[14] ?? '';$fields[15]=$live[15] ?? '';
        }
        sps_article_save_row($current['dir'],$id,$id,implode('^',$fields),$bytes,$current['lines']);
    }
}
