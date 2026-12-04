<?php
require_once __DIR__.'/file-stream.php';
// Physical backend operations. Callers must resolve the root and enforce ACL,
// reference guards, destination policy and the relevant write/backup gate.
function cms_file_disk_directory(string $path): bool {
    clearstatcache(true,$path);
    return !is_link($path)&&is_dir($path)&&realpath($path)===$path;
}
function cms_file_disk_kind(string $path): ?string {
    if (cms_file_disk_directory($path)) return 'directory';
    return cms_file_regular_stat($path)!==null?'file':null;
}
function cms_file_disk_target(string $path): void {
    $name=basename($path);
    if ($name===''||in_array($name,['.','..'],true)||str_ends_with($path,'/')||!cms_file_disk_directory(dirname($path)))
        throw new RuntimeException('Invalid storage destination.');
    clearstatcache(true,$path);
    if (file_exists($path)||is_link($path)) throw new RuntimeException('Storage destination already exists.');
}
function cms_file_disk_create_directory(string $path,int $mode): void {
    cms_file_disk_target($path);
    if (!@mkdir($path,$mode)) throw new RuntimeException('Could not create directory.');
}
function cms_file_disk_create_empty(string $path,int $mode): void {
    cms_file_disk_target($path);
    $out=@fopen($path,'xb');
    if (!$out) throw new RuntimeException('Could not create file.');
    try {if (!chmod($path,$mode)) throw new RuntimeException('Could not set file permissions.');}
    catch(Throwable $e) {fclose($out);@unlink($path);throw $e;}
    fclose($out);
}
// File link creation is exclusive even if a competing writer creates the
// destination after preflight. A stage remains owned by its caller.
function cms_file_disk_link(string $source,string $target): void {
    if (cms_file_regular_stat($source)===null) throw new RuntimeException('Storage source unavailable.');
    cms_file_disk_target($target);
    if (!@link($source,$target)) throw new RuntimeException('Could not publish file.');
}
function cms_file_disk_move(string $source,string $target,string $kind,bool $reservedTarget=false): void {
    if (!in_array($kind,['file','directory'],true)||cms_file_disk_kind($source)!==$kind)
        throw new RuntimeException('Storage source unavailable.');
    cms_file_disk_target($target);
    $from=@stat($source);$to=@stat(dirname($target));
    if (!$from||!$to||$from['dev']!==$to['dev']) throw new RuntimeException('Storage move requires the same device.');
    if ($kind==='directory'||$reservedTarget) {
        // Directory rename needs the enclosing writer gate. A reserved file
        // target is an absent entry in a caller-created private directory;
        // rename preserves the atomic trash move rather than leaving two links.
        if (str_starts_with($target,$source.'/')||!@rename($source,$target)) throw new RuntimeException('Could not move storage resource.');
        return;
    }
    cms_file_disk_link($source,$target);
    if (!@unlink($source)) {
        if (!@unlink($target)) throw new RuntimeException('File move rollback failed; both copies require review.');
        throw new RuntimeException('Could not complete file move.');
    }
}
