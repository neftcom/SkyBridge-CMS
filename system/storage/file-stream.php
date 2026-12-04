<?php
// Common byte-stream implementation. The caller owns authorization, logical
// identity, storage transaction and publication. A stream is never an ACL.
const CMS_FILE_BLOCK_BYTES=262144;
function cms_file_stream_temp() {
    $stream=fopen('php://temp/maxmemory:1048576','w+b');
    if (!$stream) throw new RuntimeException('Temporary file stream unavailable.');
    return $stream;
}
function cms_file_stream_blocks($stream,int $blockSize=CMS_FILE_BLOCK_BYTES): iterable {
    if (!is_resource($stream)||get_resource_type($stream)!=='stream'||$blockSize<1)
        throw new InvalidArgumentException('Invalid file stream or block size.');
    while (!feof($stream)) {
        $block='';
        while (strlen($block)<$blockSize&&!feof($stream)) {
            $part=fread($stream,$blockSize-strlen($block));
            if ($part===false||($part===''&&!feof($stream))) throw new RuntimeException('File stream unreadable.');
            $block.=$part;
        }
        if ($block!=='') yield $block;
    }
}
function cms_file_stream_write($stream,string $bytes): void {
    if (!is_resource($stream)||get_resource_type($stream)!=='stream') throw new InvalidArgumentException('Invalid output stream.');
    $size=strlen($bytes);$offset=0;
    while ($offset<$size) {
        $n=fwrite($stream,substr($bytes,$offset));
        if ($n===false||$n===0) throw new RuntimeException('File stream write failed.');
        $offset+=$n;
    }
}
final class CmsFileDigest {
    private HashContext $hash;
    private int $bytes=0;
    public function __construct(private ?int $limit=null) {
        if ($limit!==null&&$limit<0) throw new InvalidArgumentException('Invalid file budget.');
        $this->hash=hash_init('sha256');
    }
    public function add(string $part): void {
        $size=strlen($part);
        if ($size>($this->limit??PHP_INT_MAX)-$this->bytes) throw new LengthException('File budget exceeded.');
        $this->bytes+=$size;hash_update($this->hash,$part);
    }
    public function result(): array {
        return ['bytes'=>$this->bytes,'sha256'=>hash_final(hash_copy($this->hash))];
    }
    public function verify(int $bytes,string $sha256): void {
        $actual=$this->result();
        if ($actual['bytes']!==$bytes||!hash_equals($sha256,$actual['sha256'])) throw new RuntimeException('Stored file integrity mismatch.');
    }
}
function cms_file_stream_measure($source,$sink=null,?int $limit=null): array {
    $digest=new CmsFileDigest($limit);
    foreach(cms_file_stream_blocks($source) as $part) {
        $digest->add($part);
        if ($sink!==null) cms_file_stream_write($sink,$part);
    }
    return $digest->result();
}
// SQLite versions and backup scans share the same ordered-content verifier.
// A zero-byte file has no blocks. The verifier never publishes its sink.
final class CmsFileSequence {
    private CmsFileDigest $digest;
    private int $ordinal=0;
    public function __construct(private int $bytes,private string $sha256,private int $blockSize=CMS_FILE_BLOCK_BYTES) {
        if ($blockSize<1) throw new InvalidArgumentException('Invalid file block size.');
        $this->digest=new CmsFileDigest($bytes);
    }
    public function add(int $ordinal,$part,$sink=null): void {
        if (is_resource($part)) $part=stream_get_contents($part,$this->blockSize+1);
        if ($ordinal!==$this->ordinal||!is_string($part)||$part===''||strlen($part)>$this->blockSize)
            throw new RuntimeException('File block sequence mismatch.');
        try {$this->digest->add($part);} catch(LengthException $e) {throw new RuntimeException('File block length mismatch.',0,$e);}
        if ($sink!==null) cms_file_stream_write($sink,$part);
        ++$this->ordinal;
    }
    public function finish(): void {$this->digest->verify($this->bytes,$this->sha256);}
}
// Physical storage adapter. Only use an already authorized/resolved absolute
// path. Reject substitutions before opening; return a pinned regular stream.
function cms_file_regular_stat(string $path): ?array {
    clearstatcache(true,$path);
    if (is_link($path)||!is_file($path)||realpath($path)!==$path) return null;
    $stat=@stat($path);
    return $stat&&($stat['mode']&0170000)===0100000&&$stat['size']>=0?$stat:null;
}
function cms_file_stat_identity(array $stat): array {
    return [$stat['dev'],$stat['ino'],$stat['size'],$stat['mtime'],$stat['ctime']];
}
function cms_file_open_regular(string $path) {
    $before=cms_file_regular_stat($path);
    if ($before===null||!($stream=@fopen($path,'rb'))) return null;
    $opened=fstat($stream);$live=cms_file_regular_stat($path);
    if (!$opened||($opened['mode']&0170000)!==0100000||$live===null||
        cms_file_stat_identity($before)!==cms_file_stat_identity($opened)||cms_file_stat_identity($opened)!==cms_file_stat_identity($live)) {
        fclose($stream);return null;
    }
    return $stream;
}
function cms_file_measure_regular(string $path,?int $limit=null,$sink=null): array {
    $in=cms_file_open_regular($path);
    if ($in===null) throw new RuntimeException('File source unavailable.');
    try {
        $before=fstat($in);
        if (!$before) throw new RuntimeException('File metadata unavailable.');
        if ($limit!==null&&$before['size']>$limit) throw new LengthException('File budget exceeded.');
        $result=cms_file_stream_measure($in,$sink,$limit);
        $after=fstat($in);
        if (!$after||cms_file_stat_identity($before)!==cms_file_stat_identity($after)||$result['bytes']!==$before['size'])
            throw new RuntimeException('File source changed.');
        return $result;
    } finally {fclose($in);}
}
function cms_file_utf8_valid(string $text,bool $rejectNul=false): bool {
    return preg_match('//u',$text)===1&&(!$rejectNul||!str_contains($text,"\0"));
}
// Preserve incomplete multibyte sequences between blocks. Text format policy
// (including whether NUL is accepted) is chosen by the calling resource.
function cms_file_utf8_stream($stream,bool $rejectNul=false): void {
    if (!is_resource($stream)||!rewind($stream)) throw new RuntimeException('File stream unavailable.');
    $tail='';
    try {
        foreach(cms_file_stream_blocks($stream) as $block) {
            $part=$tail.$block;$tail='';
            if ($rejectNul&&str_contains($part,"\0")) throw new InvalidArgumentException('NUL in text file.');
            if (cms_file_utf8_valid($part)) continue;
            $valid=false;
            for($n=1;$n<=min(3,strlen($part));++$n) {
                $candidate=substr($part,-$n);
                if (!preg_match('/^(?:[\xC2-\xDF]|[\xE0-\xEF][\x80-\xBF]?|[\xF0-\xF4][\x80-\xBF]{0,2})$/D',$candidate)) continue;
                $lead=ord($candidate[0]);$width=$lead<0xe0?2:($lead<0xf0?3:4);
                if ($n<$width&&cms_file_utf8_valid(substr($part,0,-$n))) {$tail=$candidate;$valid=true;break;}
            }
            if (!$valid) throw new InvalidArgumentException('File is not UTF-8 text.');
        }
        if ($tail!=='') throw new InvalidArgumentException('Incomplete UTF-8 text.');
    } finally {if (!rewind($stream)) throw new RuntimeException('File stream cannot rewind.');}
}
// Delivery uses the caller's already authorized and pinned stream. A transport
// can select a byte range without introducing a second byte-copy mechanism.
function cms_file_stream_send($stream,int $bytes): bool {
    if (!is_resource($stream)||$bytes<0) throw new InvalidArgumentException('Invalid delivery stream.');
    while ($bytes>0&&!connection_aborted()) {
        $part=fread($stream,min(65536,$bytes));
        if ($part===false||$part==='') return false;
        echo $part;$bytes-=strlen($part);
    }
    return $bytes===0;
}
