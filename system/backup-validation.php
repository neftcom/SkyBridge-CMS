<?php
require_once __DIR__.'/core/backup-selection-format.php';
// Preflight the complete manifest before creating a staging directory.
// Size limits apply to the manifest and available disk, not to original documents.
function sps_backup_preflight(array $manifest,array $entries,array $roots,int $available): array {
    $version=$manifest['version']??null;
    if (!in_array($version,[1,2],true) || !is_array($manifest['files'] ?? null) || !$manifest['files'])
        throw new RuntimeException('Invalid backup manifest.');
    if ($version===2) cms_backup_selection_manifest($manifest);
    $members=[];$paths=[];$total=0;
    foreach ($entries as $entry) {
        $name=$entry['name'] ?? null;$size=$entry['size'] ?? null;
        if (!is_string($name) || $name==='' || !is_int($size) || $size<0 || array_key_exists($name,$members))
            throw new RuntimeException('Invalid or duplicate archive member.');
        if (($entry['encrypted'] ?? false) || ($entry['special'] ?? false))
            throw new RuntimeException('Encrypted or special archive member.');
        $members[$name]=$size;
    }
    if (!isset($members['manifest.json']) || count($members)!==count($manifest['files'])+1)
        throw new RuntimeException('Archive members do not match manifest.');
    foreach ($manifest['files'] as $name=>$digest) {
        if (!is_string($name) || !array_key_exists($name,$members)) throw new RuntimeException('Missing archive member.');
        $directory=str_ends_with($name,'/');$path=$directory?substr($name,0,-1):$name;
        if ($path==='' || str_starts_with($path,'/') || str_ends_with($path,'/') || !preg_match('//u',$path)
            || preg_match('~(?:^|/)\.|//|[\x00-\x1f\x7f:]~',$path) || str_contains($path,'\\') || isset($paths[$path]))
            throw new RuntimeException('Unsafe or conflicting archive path.');
        $private=str_starts_with($path,'data/private/user-files/');
        $allowed=!$directory&&in_array('articles',$manifest['include']??[],true)&&($path==='data/private/core/site.sqlite3'||$path==='data/private/backup-policy.json'||($private&&preg_match('~^data/private/user-files/[a-f0-9]{32}$~D',$path)&&isset($manifest['files']['data/private/core/site.sqlite3'])));
        if ($version===2) {
            $allowed=!$directory&&($path==='selection/records.jsonl'||str_starts_with($path,'data/media/'));
        } else foreach ($roots as $root) if (($directory && $path===$root) || str_starts_with($path,$root.'/')) {$allowed=true;break;}
        if (!$allowed) throw new RuntimeException('Archive member outside permitted content roots.');
        $size=$members[$name];
        if ($directory?($digest!==null || $size!==0):(!is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest)))
            throw new RuntimeException('Invalid backup digest or directory.');
        if ($size>$available-$total) throw new RuntimeException('Insufficient free space to restore backup.');
        $total+=$size;$paths[$path]=$directory?'directory':'file';
    }
    foreach ($paths as $path=>$type) {
        $parent=dirname($path);
        while ($parent!=='.') {
            if (($paths[$parent] ?? null)==='file') throw new RuntimeException('File used as archive directory.');
            $parent=dirname($parent);
        }
    }
    return ['bytes'=>$total,'members'=>$members];
}

// Verify exact byte count and digest, optionally streaming into a restore file.
// Passing null verifies the ZIP member without creating an extracted copy.
function sps_backup_copy_checked($in,$out,int $size,string $digest): void {
    $hash=hash_init('sha256');$written=0;
    while (!feof($in)) {
        $chunk=fread($in,65536);
        if ($chunk===false || ($chunk==='' && !feof($in))) throw new RuntimeException('Could not read backup member.');
        $length=strlen($chunk);
        if ($length>$size-$written) throw new RuntimeException('Backup member exceeds declared size.');
        if ($out!==null && $length && fwrite($out,$chunk)!==$length) throw new RuntimeException('Could not write restored member.');
        hash_update($hash,$chunk);$written+=$length;
    }
    if ($written!==$size || !hash_equals($digest,hash_final($hash))) throw new RuntimeException('SHA-256 or member size mismatch.');
    if ($out!==null && !fflush($out)) throw new RuntimeException('Could not flush restored member.');
}

// A verified ZIP stream is not proof of the bytes stored in the restored file.
// Reopen only after closing the writer, and verify the actual staging output.
function sps_backup_verify_restored_file(string $path,int $size,string $digest): void {
    if (is_link($path) || !is_file($path) || !($in=@fopen($path,'rb')))
        throw new RuntimeException('Could not read restored member.');
    try {sps_backup_copy_checked($in,null,$size,$digest);}
    finally {fclose($in);}
}
