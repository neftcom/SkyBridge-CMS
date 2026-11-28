<?php
require_once dirname(__DIR__,3).'/system/core/module-store.php';
require_once __DIR__.'/article.php';
require_once dirname(__DIR__,3).'/system/storage/paths.php';
require_once dirname(__DIR__,3).'/system/editor-revision.php';
// Each article carries its own lineage so changing its URL keeps the versions together.
function sps_history_time_column($kind) {
    if ($kind!=='page') throw new InvalidArgumentException('Unknown history kind.');
    return 6;
}
function sps_history_columns($kind,$row) {
    $fields=explode('<||>',$row);
    unset($fields[sps_history_time_column($kind)]);
    if ($kind==='page') {
        $fields[7]=$fields[7] ?? 'def/template';$fields[8]=$fields[8] ?? '1';unset($fields[10]);
    }
    return array_filter($fields,static fn($value)=>$value!=='');
}
function sps_history_path($kind,$lineage) {
    if ($kind!=='page' || !is_string($lineage)
        || !preg_match('/^[a-f0-9]{32}$/D',$lineage)) throw new RuntimeException('Не удалось открыть историю материала.');
    return sps_data_path('history/'.$kind.'/'.$lineage);
}
function sps_history_versions($dir) {
    if (is_link($dir)) throw new RuntimeException('Недопустимый каталог истории.');
    $files=array_values(array_filter(cms_store_glob($dir.'/*.dat') ?: [],static fn($path)=>!is_link($path) && cms_record_is_file($path) && preg_match('/^\d{8}-\d{6}-\d{6}-[0-9a-f]{8}\.dat$/D',basename($path))));
    rsort($files,SORT_STRING);
    return $files;
}
function sps_history_snapshot(string $kind,string $lineage,string $row,array $article): string {
    $dir=sps_history_path($kind,$lineage);
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Не удалось создать историю материала.');
    $version=(new DateTimeImmutable())->format('Ymd-His-u').'-'.bin2hex(random_bytes(4));
    $path=$dir.'/'.$version.'.dat';
    sps_article_atomic($path,sps_article_bytes(['saved'=>time(),'row'=>$row,'article'=>$article]));
    return $path;
}
function sps_history_finish(?string $snapshot): void {
    if ($snapshot) foreach (array_slice(sps_history_versions(dirname($snapshot)),20) as $old)
        if (!@cms_record_unlink($old)) error_log('SPS: history retention cleanup failed');
}
function sps_history_install(array $files,array $expected,?string $snapshot,?array $catalogChange=null): void {
    try {sps_storage_write_batch($files,$expected,$catalogChange);}
    catch (Throwable $error) {
        // Keep the recovery snapshot if even rollback itself failed.
        if ($snapshot && !($error instanceof SpsStorageRollbackException) && cms_record_is_file($snapshot)) @cms_record_unlink($snapshot);
        throw $error;
    }
    sps_history_finish($snapshot);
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
        $snapshot=sps_history_snapshot($kind,$lineage,$oldRow,$previous);
        $version=basename($snapshot,'.dat');
    }
    $record['history_id']=$lineage;$record['history_version']=$version;
    return sps_article_bytes($record);
}
// Install the body and its index together while the caller holds the section lock.
function sps_history_write_pair($body,$bytes,$index,$indexBytes,$before,$snapshot) {
    sps_history_install([$body=>$bytes,$index=>$indexBytes],[$body=>$before],$snapshot);
}
function sps_history_lock($dir,$exclusive=true) {
    return sps_storage_lock($dir.'/write.lock',(bool)$exclusive);
}
function sps_history_page_write($id,$row,$bytes,?string $renameFrom=null) {
    require_once dirname(__DIR__,3).'/system/page-routes.php';
    global $Config;
    $dir=sps_data_path('pages');$body=$dir.'/page_'.$id.'.dat';$cfg=$dir.'/cfg_'.$id.'.dat';
    $previous=$renameFrom ?? (Page::exists($id)?$id:null);
    $list=sps_page_route_list();$next=sps_page_list_plan($list,$previous,$id,$Config->indexPage ?? 'index');
    if ($previous!==null && !Page::exists($previous)) throw new RuntimeException('Страница больше недоступна.');
    $moved=$previous!==null && $previous!==$id;
    if ($previous!==$id && (cms_record_exists($body)||is_link($body)||cms_record_exists($cfg)||is_link($cfg)))
        throw new RuntimeException('Целевой адрес уже занят файлом.');
    $before=$previous===null?null:sps_editor_revision_file($dir.'/page_'.$previous.'.dat');
    $oldRow=$previous===null?null:sps_editor_revision_file($dir.'/cfg_'.$previous.'.dat');
    // Existing module-backed sections retain their URLs: settings and
    // integrations may refer to them outside editorial HTML.
    if ($moved && ((explode('<||>',$oldRow)[5] ?? 'no/module')!=='no/module' || (explode('<||>',$row)[5] ?? 'no/module')!=='no/module'))
        throw new RuntimeException('Адрес страницы с подключенным модулем закреплен за разделом.');
    $row=sps_page_with_uid($row,$previous===null?bin2hex(random_bytes(16)):sps_page_uid($previous,$oldRow));
    require_once dirname(__DIR__,3).'/system/page-composition.php';
    $record=sps_article_decode($bytes);$previousRecord=$before===null?null:sps_article_decode($before);
    $tabChanges=[];
    if (isset($previousRecord['page_tabs']))
        $previousRecord['page_tabs']=sps_page_tabs_identify($previous,$previousRecord['page_tabs']);
    if (isset($record['page_tabs'])) {
        $record['page_tabs']=sps_page_tabs_identify($previous ?? $id,$record['page_tabs']);
        if ($previous===null) {
            // A copied page is a distinct material, including its tabs.
            foreach ($record['page_tabs'] as &$tab) $tab['uid']=bin2hex(random_bytes(16));
            unset($tab);
        } else {
            $tabChanges=sps_page_tab_renames($previousRecord['page_tabs'] ?? [],$record['page_tabs']);
            foreach ($tabChanges as $old=>$new)
                if (sps_page_tab_address_fixed($previous,$old)) throw new RuntimeException('Адрес штатной вкладки закреплен.');
        }
        $bytes=sps_article_bytes($record);
    }
    $locks=[];$snapshot=null;
    try {
        $files=[];$expected=[];
        if ($moved || $tabChanges) {
            $origin=sps_site_origin_from_server();
            $bytes=sps_page_relink_record($bytes,$previous,$id,$origin,$tabChanges);
            [$files,$expected]=sps_page_relink_files($list,$previous,$id,$locks,$tabChanges);
        }
        require_once dirname(__DIR__,3).'/system/core/db.php';
        $db=cms_db();
        // Page, related content, navigation and history use one SQL transaction.
        cms_transaction($db,static function(PDO $db) use($id,$previous,$oldRow,$row,$previousRecord,$before,$bytes,$files,$expected) {
            $snapshot=null;
            if ($before!==null) $bytes=sps_history_prepare('page',$oldRow,$row,$previousRecord,$bytes,$snapshot);
            if ($files) sps_storage_write_batch($files,$expected);
            cms_page_write_inside($db,$id,$row,$bytes,$previous,$oldRow,$before);
            sps_history_finish($snapshot);
        });
    } finally {foreach(array_reverse($locks) as $lock) fclose($lock);}
}
function sps_history_current($kind,$id) {
    if ($kind!=='page' || !System::validPath($id)) throw new RuntimeException('Материал не найден.');
    if ($kind==='page') {
        if (!Page::exists($id)) throw new RuntimeException('Страница не найдена.');
        $dir=sps_data_root().'/pages';$row=sps_editor_revision_file($dir.'/cfg_'.$id.'.dat');
        $body=$dir.'/page_'.$id.'.dat';$edit='editor.php?page='.rawurlencode($id);$lines=[];
    }
    $raw=sps_editor_revision_file($body);$article=sps_article_decode($raw);
    $history=isset($article['history_id'])?sps_history_path($kind,$article['history_id']):null;
    // Keep the established page-draft base token compatible across upgrades.
    $revision=hash('sha256',sps_article_bytes([$row,$article]));
    return compact('dir','row','article','history','revision','lines','edit');
}
function sps_history_load($current,$version) {
    if (!$current['history'] || !is_string($version) || !preg_match('/^\d{8}-\d{6}-\d{6}-[0-9a-f]{8}$/D',$version))
        throw new RuntimeException('Версия не найдена.');
    $file=$current['history'].'/'.$version.'.dat';
    $record=json_decode(sps_editor_revision_file($file),true,512,JSON_THROW_ON_ERROR);
    if (!is_array($record) || !is_string($record['row'] ?? null) || !is_array($record['article'] ?? null)
        || ($record['article']['schema'] ?? null)!=='sps.article') throw new RuntimeException('Повреждена версия материала.');
    sps_article_decode(sps_article_bytes($record['article']));
    return $record;
}
function sps_history_restore($kind,$id,$current,$version,$revision) {
    // Caller holds the write lock: always compare with the live record again.
    $live=sps_history_current($kind,$id);
    if (!is_string($revision) || !hash_equals($live['revision'],$revision) || !hash_equals($current['revision'],$live['revision'])) throw new RuntimeException('Материал уже изменен. Обновите историю перед восстановлением.');
    $current=$live;
    $saved=sps_history_load($current,$version);
    $fields=explode('<||>',$saved['row']);
    $fields[sps_history_time_column($kind)]=(string)time();
    sps_history_page_write($id,implode('<||>',$fields),sps_article_bytes($saved['article']));
}
