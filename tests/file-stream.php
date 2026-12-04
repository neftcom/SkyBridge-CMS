<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/storage/file-stream.php';
$n=0;
function fs_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function fs_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|LengthException|RuntimeException $e){fs_check(true,'rejected');return;}throw new LogicException('Invalid file operation accepted.');}
function fs_stream(string $bytes) {$s=cms_file_stream_temp();cms_file_stream_write($s,$bytes);rewind($s);return $s;}
foreach(['',"\0\xff",'hello',str_repeat('abc',CMS_FILE_BLOCK_BYTES),random_bytes(CMS_FILE_BLOCK_BYTES+17)] as $bytes) {
    $source=fs_stream($bytes);$sink=cms_file_stream_temp();
    try {
        $parts=iterator_to_array(cms_file_stream_blocks($source));
        fs_check(implode('',$parts)===$bytes,'blocks preserve bytes');
        fs_check(count($parts)===(int)ceil(strlen($bytes)/CMS_FILE_BLOCK_BYTES),'block count');
        foreach($parts as $i=>$part) fs_check(strlen($part)===min(CMS_FILE_BLOCK_BYTES,strlen($bytes)-$i*CMS_FILE_BLOCK_BYTES),'block size');
        rewind($source);$receipt=cms_file_stream_measure($source,$sink,strlen($bytes));
        fs_check($receipt===['bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)],'stream receipt');
        rewind($sink);fs_check(stream_get_contents($sink)===$bytes,'copy bytes');
        $verifier=new CmsFileSequence(strlen($bytes),hash('sha256',$bytes));
        foreach($parts as $i=>$part) $verifier->add($i,$part);
        $verifier->finish();fs_check(true,'version verification');
        if ($bytes!=='') {rewind($source);fs_reject(fn()=>cms_file_stream_measure($source,null,strlen($bytes)-1));}
        rewind($source);ob_start();$complete=cms_file_stream_send($source,strlen($bytes));$out=ob_get_clean();
        fs_check($complete&&$out===$bytes,'delivery bytes');
        rewind($source);ob_start();$complete=cms_file_stream_send($source,strlen($bytes)+1);$out=ob_get_clean();
        fs_check(!$complete&&$out===$bytes,'incomplete delivery not successful');
    } finally {fclose($source);fclose($sink);}
}
$seq=new CmsFileSequence(3,hash('sha256','abc'));
fs_reject(fn()=> $seq->add(1,'abc'));
fs_reject(fn()=> $seq->add(0,''));
fs_reject(fn()=> $seq->add(0,'abcd'));
fs_reject(fn()=> $seq->add(0,str_repeat('x',CMS_FILE_BLOCK_BYTES+1)));
fs_reject(fn()=> $seq->finish());
$blob=fs_stream('abc');$seq->add(0,$blob);fclose($blob);$seq->finish();fs_check(true,'PDO LOB stream');
$wrong=new CmsFileSequence(3,hash('sha256','xyz'));$wrong->add(0,'abc');fs_reject(fn()=>$wrong->finish());
$d=new CmsFileDigest(3);$d->add('a');fs_reject(fn()=>$d->add('abc'));$d->add('bc');$d->verify(3,hash('sha256','abc'));fs_check(true,'budget rejection preserves digest');
foreach(['','abc',"Привет","😀",str_repeat('x',CMS_FILE_BLOCK_BYTES-1)."é",str_repeat('x',CMS_FILE_BLOCK_BYTES-2)."😀",str_repeat('x',CMS_FILE_BLOCK_BYTES-3)."😀\r\n","a\0b"] as $bytes) {
    $stream=fs_stream($bytes);try {cms_file_utf8_stream($stream);fs_check(stream_get_contents($stream)===$bytes,'UTF-8 stream preserved');}finally {fclose($stream);}
}
foreach(["\xff","\xc2","\xe0\x80\x80","\xed\xa0\x80","\xf4\x90\x80\x80",str_repeat('x',CMS_FILE_BLOCK_BYTES-1)."\xc2x",str_repeat('x',CMS_FILE_BLOCK_BYTES-1)."\xf0\x9f"] as $bytes) {
    $stream=fs_stream($bytes);try {fs_reject(fn()=>cms_file_utf8_stream($stream));fs_check(ftell($stream)===0,'rejected stream rewound');}finally {fclose($stream);}
}
$stream=fs_stream("a\0b");try {fs_reject(fn()=>cms_file_utf8_stream($stream,true));}finally {fclose($stream);}
fs_check(!cms_file_utf8_valid("a\0b",true)&&cms_file_utf8_valid("a\0b"),'separate text policies');
$dir=sys_get_temp_dir().'/cms-stream-'.bin2hex(random_bytes(12));mkdir($dir,0700);
try {
    $path=$dir.'/original';file_put_contents($path,'before');$stat=cms_file_regular_stat($path);
    fs_check($stat!==null&&$stat['size']===6,'regular metadata');
    fs_check(cms_file_stat_identity($stat)===[$stat['dev'],$stat['ino'],$stat['size'],$stat['mtime'],$stat['ctime']],'stable fingerprint');
    fs_check(cms_file_measure_regular($path)===['bytes'=>6,'sha256'=>hash('sha256','before')],'regular digest');
    fs_reject(fn()=>cms_file_measure_regular($path,5));
    $in=cms_file_open_regular($path);fs_check(is_resource($in),'pin original');
    rename($path,$dir.'/previous');file_put_contents($path,'after!');
    fs_check(stream_get_contents($in)==='before','pinned bytes survive replacement');fclose($in);
    fs_check(cms_file_stat_identity(cms_file_regular_stat($path))!==cms_file_stat_identity($stat),'replacement invalidates identity');
    symlink($path,$dir.'/alias');fs_check(cms_file_regular_stat($dir.'/alias')===null&&cms_file_open_regular($dir.'/alias')===null,'file symlink denied');
    mkdir($dir.'/child');symlink($dir.'/child',$dir.'/linkdir');file_put_contents($dir.'/child/file','secret');
    fs_check(cms_file_open_regular($dir.'/linkdir/file')===null,'parent symlink denied');
    fs_check(cms_file_open_regular($dir.'/missing')===null&&cms_file_open_regular($dir)===null,'missing and directory rejected');
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir($dir);
}
echo "PASS: $n common file stream, integrity, text and physical source checks.\n";
