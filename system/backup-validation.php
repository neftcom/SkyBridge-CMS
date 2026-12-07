<?php
require_once __DIR__.'/core/backup-selection-format.php';
require_once __DIR__.'/storage/file-stream.php';
// Preflight the complete manifest before creating a staging directory.
// Size limits apply to the manifest and available disk, not to original documents.
function sps_backup_preflight(array $manifest,array $entries,array $roots,int $available,?array $portableMembers=null): array {
    $version=$manifest['version']??null;
    $portable=$version===3&&$portableMembers!==null;
    if ((!in_array($version,[1,2],true)&&!$portable) || !is_array($manifest['files'] ?? null) || !$manifest['files'])
        throw new RuntimeException('Invalid backup manifest.');
    if ($version===2) cms_backup_selection_manifest($manifest);
    // Version 3 is available only to an independently verified portable
    // composition. Ordinary site backup discovery/restore cannot accept it.
    if($portable&&(($manifest['kind']??null)!=='portable-database-fixture'||
        !array_is_list($portableMembers)||array_keys($manifest['files'])!==$portableMembers))
        throw new RuntimeException('Unexpected portable backup member inventory.');
    $portableSet=$portable?array_fill_keys($portableMembers,true):[];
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
        $allowed=!$directory&&in_array('articles',$manifest['include']??[],true)&&in_array($path,['data/private/core/site.sqlite3','data/private/backup-policy.json'],true);
        if ($version===2) {
            $allowed=!$directory&&$path==='selection/records.jsonl';
        } elseif($portable) {
            $allowed=!$directory&&isset($portableSet[$path])&&preg_match('~^portable/[a-z][a-z0-9_]*\.jsonl$~D',$path)===1;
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
    try {$receipt=cms_file_stream_measure($in,$out,$size);}
    catch(LengthException $e) {throw new RuntimeException('Backup member exceeds declared size.',0,$e);}
    if ($receipt['bytes']!==$size||!hash_equals($digest,$receipt['sha256'])) throw new RuntimeException('SHA-256 or member size mismatch.');
    if ($out!==null&&!fflush($out)) throw new RuntimeException('Could not flush restored member.');
}

// A verified ZIP stream is not proof of the bytes stored in the restored file.
// Reopen only after closing the writer, and verify the actual staging output.
function sps_backup_verify_restored_file(string $path,int $size,string $digest): void {
    try {$receipt=cms_file_measure_regular($path,$size);}
    catch(LengthException $e) {throw new RuntimeException('Backup member exceeds declared size.',0,$e);}
    if ($receipt['bytes']!==$size||!hash_equals($digest,$receipt['sha256'])) throw new RuntimeException('SHA-256 or member size mismatch.');
}

// Shared ZIP member metadata. The archive's external file type and
// encryption flag are checked before any member is consumed.
function sps_backup_zip_entries(ZipArchive $zip): array {
    $entries=[];
    for ($i=0;$i<$zip->numFiles;$i++) {
        $entry=$zip->statIndex($i);
        if (!$entry || !$zip->getExternalAttributesIndex($i,$opsys,$attrs))
            throw new RuntimeException('Не удалось проверить тип элемента архива.');
        $mode=$opsys===3?(($attrs>>16)&0170000):0;
        $entry['special']=!in_array($mode,[0,str_ends_with($entry['name'],'/')?0040000:0100000],true);
        $entry['encrypted']=($entry['encryption_method'] ?? 0)!==0;
        $entries[]=$entry;
    }
    return $entries;
}
