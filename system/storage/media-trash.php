<?php
require_once dirname(__DIR__).'/core/locale.php';
require_once __DIR__.'/media-usage.php';
require_once __DIR__.'/media-location.php';
require_once dirname(__DIR__).'/private-storage.php';
require_once dirname(__DIR__).'/storage-atomic.php';

// Existing content-backup gate serializes destructive file actions with
// editorial writes. Each entry is one recoverable filesystem move.
function sps_trash_dir(): string {return sps_private_area('media-trash');}
function sps_trash_read(string $id): array {
    try {cms_file_id128($id);} catch(InvalidArgumentException $e) {throw new InvalidArgumentException(cms_mt('file_manager','trash_invalid'),0,$e);}
    $dir=sps_data_path('private/media-trash/'.$id);
    $record=sps_storage_json_read($dir.'/entry.json');
    if (($record['schema'] ?? '')!=='sps.media-trash' || ($record['id'] ?? '')!==$id
        || !is_string($record['relative'] ?? null) || !is_int($record['removed'] ?? null)
        || !in_array($record['type'] ?? null,['file','directory'],true)
        || !cms_file_relative_valid($record['relative'],'media-admin'))
        throw new RuntimeException(cms_mt('file_manager','trash_corrupt'));
    $payload=$dir.'/payload';
    if (cms_file_disk_kind($payload)!==$record['type']) throw new RuntimeException(cms_mt('file_manager','trash_unavailable'));
    return array_replace($record,['payload'=>$payload,'dir'=>$dir]);
}
function sps_trash_entries(): array {
    $root=sps_trash_dir();$out=[];$errors=[];
    foreach(new FilesystemIterator($root,FilesystemIterator::SKIP_DOTS) as $entry) {
        $id=$entry->getFilename();
        try {cms_file_id128($id);} catch(InvalidArgumentException $e) {continue;}
        try {$out[]=sps_trash_read($id);}
        catch(Throwable $error) {$errors[]=$id;}
    }
    usort($out,static fn($a,$b)=>($b['removed']<=>$a['removed']) ?: strcmp($a['id'],$b['id']));
    return ['entries'=>$out,'errors'=>$errors];
}
function sps_trash_move_one(string $path): string {
    $relative=sps_usage_relative(DR,$path);
    if (!cms_file_relative_valid($relative,'media-admin')) throw new RuntimeException(cms_mt('file_manager','item_bad_name'));
    $root=sps_trash_dir();$id=bin2hex(random_bytes(16));$dir=$root.'/'.$id;
    if (stat($path)['dev']!==stat($root)['dev']) throw new RuntimeException(cms_mt('file_manager','trash_device'));
    try {cms_file_disk_create_directory($dir,0700);}
    catch(RuntimeException $e) {throw new RuntimeException(cms_mt('file_manager','trash_create_failed'),0,$e);}
    $record=['schema'=>'sps.media-trash','id'=>$id,'relative'=>$relative,'removed'=>time(),'type'=>is_dir($path)?'directory':'file'];
    try {
        // Write metadata before moving the bytes. If interrupted, a complete
        // entry can still be restored; empty/incomplete entries are reported.
        sps_storage_json_write($dir.'/entry.json',$record);
        cms_file_disk_move($path,$dir.'/payload',$record['type'],true);
    } catch(Throwable $error) {
        if (!file_exists($dir.'/payload')) {if (is_file($dir.'/entry.json')) @unlink($dir.'/entry.json');@rmdir($dir);}
        throw $error;
    }
    return $id;
}
function sps_trash_move(array $paths): array {
    sps_usage_assert_movable(DR,$paths);$done=[];
    foreach ($paths as $path) {
        try {$done[]=sps_trash_move_one($path);}
        catch(Throwable $error) {
            // Do not claim a failed batch was fully successful. Previously
            // moved objects remain individually recoverable.
            return ['moved'=>$done,'error'=>$error->getMessage()];
        }
    }
    return ['moved'=>$done,'error'=>''];
}
function sps_trash_restore(string $id): string {
    $entry=sps_trash_read($id);
    $target=cms_media_location($entry['relative'],null,'media-admin');
    $parent=dirname($target);
    if (file_exists($target) || is_link($target))
        throw new RuntimeException(cms_mt('file_manager','restore_name'));
    if (!is_dir($parent) || realpath($parent)!==$parent)
        throw new RuntimeException(cms_mt('file_manager','restore_parent'));
    if ($entry['type']==='directory') {
        // Do not restore a directory with a substituted symbolic link.
        foreach(cms_file_disk_walk($entry['payload']) as $unused) {}
    }
    if (stat($parent)['dev']!==stat($entry['payload'])['dev'])
        throw new RuntimeException(cms_mt('file_manager','restore_device'));
    cms_file_disk_move($entry['payload'],$target,$entry['type']);
    if (!@unlink($entry['dir'].'/entry.json') || !@rmdir($entry['dir']))
        error_log('SPS: restored file; trash metadata requires cleanup');
    return $entry['relative'];
}
