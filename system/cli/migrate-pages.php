<?php
// Migrate a staged installation using its own data. Default is dry run.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/storage/paths.php';
require_once DR.'/system/storage-atomic.php';
require_once DR.'/system/module-settings.php';
require_once DR.'/system/classes/System.dat';
require_once DR.'/system/classes/Page.dat';
require_once DR.'/modules/sps-expert/page-tabs.php';
require_once DR.'/system/private-storage.php';
require_once DR.'/system/content-backup.php';
function sps_page_migration_read(string $path): string {
    if (is_link($path) || !is_file($path) || realpath($path)!==$path) throw new RuntimeException('Недоступен файл '.basename($path));
    $bytes=file_get_contents($path);
    if ($bytes===false) throw new RuntimeException('Не удалось прочитать '.basename($path));
    return $bytes;
}
try {
    $command=$argv[1] ?? '--check';
    if (count($argv)>2 || !in_array($command,['--check','--apply'],true))
        throw new InvalidArgumentException('migrate-pages.php [--check|--apply]');
    sps_storage_assert_layout();
    $dir=sps_data_path('pages');
    $gate=sps_backup_lock(true);
    $lockPath=sps_data_path('pages/write.lock');
    $lock=fopen($lockPath,'c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Реестр страниц занят.');
    $list=sps_storage_json_read(sps_data_path('pages/list.dat'));
    if (!array_is_list($list) || count($list)!==count(array_unique($list,SORT_REGULAR))) throw new RuntimeException('Поврежден реестр страниц.');
    $changes=[];$totalTabs=0;
    foreach ($list as $id) {
        if (!System::validPath($id)) throw new RuntimeException('Недопустимый ID страницы.');
        $cfg=sps_page_migration_read($dir.'/cfg_'.$id.'.dat');
        if (count(explode('<||>',$cfg))<7) throw new RuntimeException('Повреждены параметры '.$id);
        $file='page_'.$id.'.dat';
        $raw=sps_page_migration_read($dir.'/'.$file);
        $old=sps_article_decode($raw);
        $new=sps_site_migrate_page_record($id,$old);
        if ($new['source_html']!==$old['source_html']) throw new RuntimeException('Изменился исходный текст '.$id);
        $totalTabs+=count(sps_site_tabs($id,$new));
        if ($old!==$new) $changes[$file]=['before'=>$raw,'after'=>sps_article_bytes($new)];
        echo $id,' ',($old===$new?'уже преобразована':'готова к преобразованию'),' ',count(sps_site_tabs($id,$new))," вкладок\n";
    }
    echo count($list)," страниц; ",$totalTabs," вкладок; ",count($changes)," изменений.\n";
    if ($command==='--check' || !$changes) exit;
    // Retain original bytes in a private, separate, verified migration backup.
    $backup=sps_private_mkdir(sps_private_area('page-migrations').'/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)));
    $receipt=['schema'=>'sps.page-migration','version'=>1,'state'=>'prepared','files'=>[]];
    foreach ($changes as $file=>$change) {
        sps_storage_atomic($backup.'/'.$file,$change['before']);
        $before=hash('sha256',$change['before']);
        if (hash_file('sha256',$backup.'/'.$file)!==$before || hash_file('sha256',$dir.'/'.$file)!==$before)
            throw new RuntimeException('Не совпала контрольная сумма '.$file);
        $receipt['files'][$file]=['before'=>$before,'after'=>hash('sha256',$change['after'])];
    }
    sps_storage_json_write($backup.'/manifest.json',$receipt);
    $written=[];
    try {
        foreach ($changes as $file=>$change) {
            sps_storage_atomic($dir.'/'.$file,$change['after'],true);$written[]=$file;
            if (hash_file('sha256',$dir.'/'.$file)!==$receipt['files'][$file]['after']) throw new RuntimeException('Ошибка проверки записи '.$file);
        }
        $receipt['state']='applied';sps_storage_json_write($backup.'/manifest.json',$receipt);
    } catch(Throwable $error) {
        foreach (array_reverse($written) as $file) sps_storage_atomic($dir.'/'.$file,$changes[$file]['before'],true);
        $receipt['state']='rolled-back';sps_storage_json_write($backup.'/manifest.json',$receipt);throw $error;
    }
    echo "Резервные исходники: ",$backup,"\n";
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
