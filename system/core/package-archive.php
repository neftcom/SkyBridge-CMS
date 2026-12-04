<?php
// The same read-only archive boundary is used for modules and vendor packages.
function cms_package_member_path($path): bool {
    if (!is_string($path)||$path===''||!preg_match('//u',$path)||preg_match('/[\x00-\x1f\x7f:\\\\]/u',$path)) return false;
    foreach(explode('/',$path) as $part) if ($part===''||$part[0]==='.') return false;
    return true;
}
function cms_package_archive_inventory(iterable $records): array {
    $files=[];$nodes=[];$declared=[];
    foreach($records as $record) {
        $name=$record['name']??null;$size=$record['size']??null;$mode=$record['mode']??null;
        $directory=is_string($name)&&str_ends_with($name,'/');$path=$directory?substr($name,0,-1):$name;
        if (!cms_package_member_path($path)||!is_int($size)||$size<0||($directory&&$size!==0)||
            ($record['encryption']??null)!==0||($mode!==0&&$mode!==($directory?0040000:0100000)))
            throw new InvalidArgumentException('Invalid package archive member.');
        $key=strtolower($path);
        if (isset($declared[$key])) throw new InvalidArgumentException('Duplicate package archive member.');
        $declared[$key]=true;
        // Include implicit parents. A directory can be explicitly listed after
        // its children, but cannot change spelling or become a regular file.
        for($part=$path;$part!=='.';$part=dirname($part)) {
            $fold=strtolower($part);$isDirectory=$part!==$path||$directory;
            if (isset($nodes[$fold])&&$nodes[$fold]!==[$part,$isDirectory])
                throw new InvalidArgumentException('Conflicting package archive path.');
            $nodes[$fold]=[$part,$isDirectory];
        }
        if (!$directory) $files[$path]=$size;
    }
    ksort($files,SORT_STRING);return $files;
}
function cms_package_zip_inventory(ZipArchive $zip): array {
    $records=(static function() use($zip): iterable {
        for($i=0;$i<$zip->numFiles;++$i) {
            $info=$zip->statIndex($i);
            if (!$info||!$zip->getExternalAttributesIndex($i,$os,$attrs))
                throw new InvalidArgumentException('Cannot inspect package archive.');
            yield ['name'=>$info['name'],'size'=>$info['size'],
                'mode'=>$os===ZipArchive::OPSYS_UNIX?($attrs>>16)&0170000:0,
                'encryption'=>$info['encryption_method']??0];
        }
    })();
    return cms_package_archive_inventory($records);
}
function cms_package_zip_open(string $path): ZipArchive {
    require_once dirname(__DIR__).'/runtime-check.php';sps_runtime_require_feature('archives');
    $zip=new ZipArchive();
    if ($zip->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS)!==true)
        throw new InvalidArgumentException('Invalid package archive.');
    return $zip;
}
function cms_package_zip_json(ZipArchive $zip,array $files,string $member): array {
    $size=$files[$member]??null;
    if (!is_int($size)||$size<1||$size>1048576) throw new InvalidArgumentException('Invalid package metadata size.');
    $raw=$zip->getFromName($member,1048577);
    if (!is_string($raw)||strlen($raw)!==$size) throw new InvalidArgumentException('Incomplete package metadata.');
    $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($data)||array_is_list($data)) throw new InvalidArgumentException('Invalid package metadata object.');
    return $data;
}
// Hash and optionally copy a declared member without executing its contents
// or allocating memory in proportion to the expanded file size.
function cms_package_zip_stream(ZipArchive $zip,string $name,int $size,$output=null): string {
    $input=$zip->getStream($name);
    if (!$input) throw new InvalidArgumentException('Cannot read package archive member.');
    $hash=hash_init('sha256');$count=0;
    try {
        while (!feof($input)) {
            $chunk=fread($input,65536);
            if ($chunk===false||($chunk===''&&!feof($input))) throw new RuntimeException('Package read failed.');
            $length=strlen($chunk);
            if ($length>$size-$count) throw new InvalidArgumentException('Package member exceeds declared size.');
            $count+=$length;hash_update($hash,$chunk);
            if ($output!==null&&fwrite($output,$chunk)!==$length) throw new RuntimeException('Package write failed.');
        }
        if ($count!==$size) throw new InvalidArgumentException('Incomplete package archive member.');
        return hash_final($hash);
    } finally {fclose($input);}
}
function cms_package_zip_digest(ZipArchive $zip,string $name,int $size,string $expected): void {
    if (!hash_equals($expected,cms_package_zip_stream($zip,$name,$size)))
        throw new InvalidArgumentException('Package member digest mismatch.');
}
function cms_package_zip_unpack(string $path,array $files,string $dir): void {
    if (!is_dir($dir)||realpath($dir)!==$dir) throw new InvalidArgumentException('Invalid private package stage.');
    $zip=cms_package_zip_open($path);
    try {
        ksort($files,SORT_STRING);
        if (cms_package_zip_inventory($zip)!==$files) throw new InvalidArgumentException('Package inventory changed.');
        foreach($files as $name=>$size) {
            $dest=$dir.'/'.$name;$parent=dirname($dest);
            if (!is_dir($parent)&&!mkdir($parent,0700,true)) throw new RuntimeException('Cannot create package directory.');
            if (realpath($parent)!==$parent) throw new InvalidArgumentException('Invalid package stage parent.');
            $output=fopen($dest,'xb');
            if (!$output) throw new RuntimeException('Cannot create package entry.');
            try {
                cms_package_zip_stream($zip,$name,$size,$output);
                if (!fflush($output)) throw new RuntimeException('Package write failed.');
            } finally {fclose($output);}
        }
    } finally {$zip->close();}
}
