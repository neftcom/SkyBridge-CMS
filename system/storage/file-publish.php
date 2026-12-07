<?php
// Internal companion of file-stream.php. Existing CLI-only private publication.
// Private recovery evidence is published once, with exact byte verification,
// file and directory flushes. The caller still owns authentication, site
// identity, the offline gate and the policy for retaining recovery points.
function cms_file_private_evidence_path(string $path,string $suffix): string {
    if(!in_array($suffix,['json','zip','png','jpg','webp','tif'],true)) throw new InvalidArgumentException('Unsupported recovery evidence type.');
    $dir=dirname($path);$mode=@fileperms($dir);
    if(PHP_SAPI!=='cli'||realpath($dir)!==$dir||!is_dir($dir)||
        !is_int($mode)||($mode&0077)!==0||!preg_match('/^[a-zA-Z0-9_-]+\.'.preg_quote($suffix,'/').'$/D',basename($path))||
        $path!==$dir.'/'.basename($path))
        throw new DomainException('Private recovery evidence directory required.');
    return $dir;
}
function cms_file_private_json_path(string $path): string {
    return cms_file_private_evidence_path($path,'json');
}
// Publish already verified, protected staged bytes without replacement.
// The caller owns staging cleanup and archive/receipt semantic checks.
function cms_file_publish_private_staged(string $temp,string $path,array $expected,string $suffix): array {
    $dir=cms_file_private_evidence_path($path,$suffix);
    $stat=cms_file_regular_stat($temp);
    if(!$stat||($stat['mode']&0077)!==0||!is_int($expected['bytes']??null)||$expected['bytes']<1||
        !is_string($expected['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$expected['sha256'])||
        cms_file_measure_regular($temp,$expected['bytes'])!==$expected)
        throw new RuntimeException('Staged recovery evidence bytes differ.');
    $out=cms_file_open_regular($temp);
    if($out===null) throw new RuntimeException('Staged recovery evidence unavailable.');
    try {if(!fsync($out)) throw new RuntimeException('Staged recovery evidence sync failed.');}
    finally {fclose($out);}
    if(!@link($temp,$path)) throw new RuntimeException('Recovery evidence already exists or publication failed.');
    $in=@fopen($dir,'r');
    if($in===false) throw new RuntimeException('Recovery evidence directory unavailable for sync.');
    try {if(!@fsync($in)) throw new RuntimeException('Recovery evidence directory sync failed.');}
    finally {fclose($in);}
    if(cms_file_measure_regular($path,$expected['bytes'])!==$expected)
        throw new RuntimeException('Published recovery evidence bytes differ.');
    return $expected;
}
function cms_file_publish_private_json(string $path,string $bytes): array {
    return cms_file_publish_private_bytes($path,$bytes,'json');
}
// Same immutable private publication for reviewed binary geographic assets.
function cms_file_publish_private_bytes(string $path,string $bytes,string $suffix): array {
    $dir=cms_file_private_evidence_path($path,$suffix);
    $expected=['bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
    $temp=$dir.'/.evidence-'.bin2hex(random_bytes(16));
    $mask=umask(0077);
    try {$out=@fopen($temp,'x+b');} finally {umask($mask);}
    if($out===false) throw new RuntimeException('Recovery evidence staging failed.');
    try {
        if(!chmod($temp,0600)) throw new RuntimeException('Recovery evidence permissions failed.');
        cms_file_stream_write($out,$bytes);
        if(!fflush($out)||!fsync($out)) throw new RuntimeException('Recovery evidence flush failed.');
        if(cms_file_measure_open_regular($temp,$out,$expected['bytes'])!==$expected)
            throw new RuntimeException('Staged recovery evidence bytes differ.');
        return cms_file_publish_private_staged($temp,$path,$expected,$suffix);
    } finally {fclose($out);unlink($temp);}
}
// Read and check the same pinned bytes against independently supplied
// expected size/hash. A self-declared archive digest is not trusted evidence.
function cms_file_read_private_json(string $path,int $bytes,string $sha256,int $budget): string {
    return cms_file_read_private_bytes($path,$bytes,$sha256,$budget,'json');
}
function cms_file_read_private_bytes(string $path,int $bytes,string $sha256,int $budget,string $suffix): string {
    cms_file_private_evidence_path($path,$suffix);
    if($bytes<1||$budget<1||$bytes>$budget||!preg_match('/^[a-f0-9]{64}$/D',$sha256))
        throw new DomainException('Invalid recovery evidence receipt.');
    $in=cms_file_open_regular($path);
    if($in===null) throw new RuntimeException('Recovery evidence unavailable.');
    try {
        $before=fstat($in);
        if(!$before||($before['mode']&0077)!==0||$before['size']!==$bytes)
            throw new RuntimeException('Unsafe recovery evidence file.');
        $raw=stream_get_contents($in,$bytes);
        $after=fstat($in);$live=cms_file_regular_stat($path);
        if(!is_string($raw)||strlen($raw)!==$bytes||!$after||!$live||
            cms_file_stat_identity($before)!==cms_file_stat_identity($after)||
            cms_file_stat_identity($after)!==cms_file_stat_identity($live)||
            ($live['mode']&0077)!==0||!hash_equals($sha256,hash('sha256',$raw)))
            throw new RuntimeException('Recovery evidence changed or checksum mismatch.');
        return $raw;
    } finally {fclose($in);}
}
