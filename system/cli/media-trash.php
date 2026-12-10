<?php
// SPDX-License-Identifier: MIT
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require_once DR.'/system/storage/media-trash-purge.php';
require_once DR.'/system/site-maintenance.php';
require_once DR.'/system/content-backup.php';
require_once DR.'/system/classes/Module.dat';
require_once DR.'/system/core/query-page.php';
try {
    $action=$argv[1]??'list';$args=array_slice($argv,2);
    if ($action==='list'&&count($args)<=1) {
        $page=cms_input_integer($args[0]??1,1);
    } elseif ($action==='preview'&&$args) {
        $selection=$args;
    } elseif ($action==='purge'&&count($args)>=3&&array_pop($args)==='--confirm') {
        $stamp=array_shift($args);$selection=$args;
    } else throw new InvalidArgumentException('media-trash.php list [PAGE] | preview all|TOKEN... | purge STAMP all|TOKEN... --confirm');
    sps_maintenance_gate();sps_storage_assert_layout();
    if (!cms_db_exists()) throw new DomainException('Media database unavailable.');
    $schema=sps_storage_lock(dirname(cms_db_path()).'/schema.lock',true,false,true,true);
    if (!is_resource($schema)) throw new DomainException('Schema operation busy.');
    $backup=null;$modules=null;
    try {
        $backup=sps_backup_lock(true,true,true);
        if (!is_resource($backup)) throw new DomainException('Backup operation busy.');
        $modules=sps_storage_lock(sps_data_path('config/module-state.lock'),true,false,true,true);
        if (!is_resource($modules)) throw new DomainException('Module operation busy.');
        $db=cms_db();$actor=cms_owner_id($db)??0;
        if ($action==='list') {
            $result=cms_transaction($db,static function(PDO $db)use($actor,$page): array {
                if ($actor<1||!cms_access_owner($db,$actor)||!cms_access_current($db,$actor)) throw new DomainException('Media trash unavailable.');
                $result=cms_array_page(cms_media_trash_entries_inside($db)['entries'],$page,100);
                foreach($result['items'] as &$item) $item['token']=cms_media_trash_token($item);
                unset($item);return $result;
            });
        } elseif ($action==='preview') {
            $result=cms_transaction($db,static fn(PDO $db)=>cms_media_trash_purge_summary(cms_media_trash_purge_plan_inside($db,$actor,DR,$selection)));
        } else $result=cms_media_trash_purge_apply($db,$actor,DR,$selection,$stamp);
        echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),PHP_EOL;
    } finally {
        if (is_resource($modules)) fclose($modules);
        if (is_resource($backup)) fclose($backup);
        fclose($schema);
    }
    exit(($result['state']??null)==='BLOCKED'?2:0);
} catch(Throwable $e) {fwrite(STDERR,"Media trash operation not confirmed. Review the current trash and existing checkpoints.\n");exit(1);}
