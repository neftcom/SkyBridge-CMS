<?php
require_once dirname(__DIR__).'/core/locale.php';
require_once __DIR__.'/media-usage.php';
require_once dirname(__DIR__).'/private-storage.php';
require_once dirname(__DIR__).'/storage-atomic.php';

// Existing content-backup gate serializes destructive file actions with
// editorial writes. Each entry is one recoverable filesystem move.
function sps_trash_dir(): string {return sps_private_area('media-trash');}
function sps_trash_read(string $id): array {
    if (!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException(cms_mt('file_manager','trash_invalid'));
    $dir=sps_data_path('private/media-trash/'.$id);
    $record=sps_storage_json_read($dir.'/entry.json');
    if (($record['schema'] ?? '')!=='sps.media-trash' || ($record['id'] ?? '')!==$id
        || !is_string($record['relative'] ?? null) || !is_int($record['removed'] ?? null)
        || !in_array($record['type'] ?? null,['file','directory'],true)
        || $record['relative']==='' || !sps_trash_relative_valid($record['relative']))
        throw new RuntimeException(cms_mt('file_manager','trash_corrupt'));
    $payload=$dir.'/payload';
    if (is_link($payload) || ($record['type']==='directory'?!is_dir($payload):!is_file($payload))
        || realpath($payload)!==$payload) throw new RuntimeException(cms_mt('file_manager','trash_unavailable'));
    return array_replace($record,['payload'=>$payload,'dir'=>$dir]);
}
function sps_trash_relative_valid(string $relative): bool {
    return $relative!=='' && !str_ends_with($relative,'/') && !str_contains($relative,'\\')
        && preg_match('~^/|//|(?:^|/)\.|[\x00-\x1f\x7f<>"\x27&?#%]~',$relative)===0;
}
function sps_trash_entries(): array {
    $root=sps_trash_dir();$out=[];$errors=[];
    foreach(new FilesystemIterator($root,FilesystemIterator::SKIP_DOTS) as $entry) {
        $id=$entry->getFilename();
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)) continue;
        try {$out[]=sps_trash_read($id);}
        catch(Throwable $error) {$errors[]=$id;}
    }
    usort($out,static fn($a,$b)=>($b['removed']<=>$a['removed']) ?: strcmp($a['id'],$b['id']));
    return ['entries'=>$out,'errors'=>$errors];
}
function sps_trash_move_one(string $path): string {
    $relative=sps_usage_relative(DR,$path);
    if (!sps_trash_relative_valid($relative)) throw new RuntimeException(cms_mt('file_manager','item_bad_name'));
    $root=sps_trash_dir();$id=bin2hex(random_bytes(16));$dir=$root.'/'.$id;
    if (stat($path)['dev']!==stat($root)['dev']) throw new RuntimeException(cms_mt('file_manager','trash_device'));
    if (!mkdir($dir,0700)) throw new RuntimeException(cms_mt('file_manager','trash_create_failed'));
    $record=['schema'=>'sps.media-trash','id'=>$id,'relative'=>$relative,'removed'=>time(),'type'=>is_dir($path)?'directory':'file'];
    try {
        // Write metadata before moving the bytes. If interrupted, a complete
        // entry can still be restored; empty/incomplete entries are reported.
        sps_storage_json_write($dir.'/entry.json',$record);
        if (!rename($path,$dir.'/payload')) throw new RuntimeException(cms_mt('file_manager','trash_move_failed'));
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
    $target=sps_data_path('media/'.$entry['relative']);
    $parent=dirname($target);
    if (file_exists($target) || is_link($target))
        throw new RuntimeException(cms_mt('file_manager','restore_name'));
    if (!is_dir($parent) || realpath($parent)!==$parent)
        throw new RuntimeException(cms_mt('file_manager','restore_parent'));
    if ($entry['type']==='directory') {
        // Do not restore a directory with a substituted symbolic link.
        foreach (sps_usage_tree($entry['payload']) as $unused) {}
    }
    if (stat($parent)['dev']!==stat($entry['payload'])['dev'])
        throw new RuntimeException(cms_mt('file_manager','restore_device'));
    if ($entry['type']==='file') {
        // Hard-link creation is exclusive even if an external writer races us.
        if (!@link($entry['payload'],$target)) throw new RuntimeException(cms_mt('file_manager','restore_file_failed'));
        if (!@unlink($entry['payload'])) {
            // Keep both copies if rollback is impossible; never lose the payload.
            @unlink($target);throw new RuntimeException(cms_mt('file_manager','restore_finish_failed'));
        }
    } elseif (!rename($entry['payload'],$target)) throw new RuntimeException(cms_mt('file_manager','restore_folder_failed'));
    if (!@unlink($entry['dir'].'/entry.json') || !@rmdir($entry['dir']))
        error_log('SPS: restored file; trash metadata requires cleanup');
    return $entry['relative'];
}
