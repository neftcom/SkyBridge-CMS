<?php
require_once __DIR__.'/paths.php';
require_once dirname(__DIR__).'/storage-atomic.php';

// Rebuildable text cache, never a source of authorization or a public URL.
function sps_pdf_search_source(string $site,string $relative): ?array {
    if (!preg_match('/\.pdf$/iD',$relative)) return null;
    $path=sps_data_path('media/'.$relative,$site);clearstatcache(true,$path);
    if (!is_file($path) || realpath($path)!==$path) return null;
    $stat=stat($path);
    if (!$stat || $stat['size']<1 || $stat['size']>64*1024*1024) return null;
    $key=hash('sha256',json_encode(['sps.pdf-text.v1',$relative,$stat['dev'],$stat['ino'],$stat['size'],$stat['mtime'],$stat['ctime']],JSON_THROW_ON_ERROR));
    return ['path'=>$path,'key'=>$key];
}
function sps_pdf_search_dir(string $site,bool $create=false): string {
    $dir=sps_data_path('cache/pdf-text',$site);
    if ($create && !is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Недоступен кеш PDF.');
    return $dir;
}
function sps_pdf_search_read(string $site,string $relative): string {
    // Every consumer must check the original file's current public visibility
    // before calling. A missing/stale cache is a title-only result.
    try {
        $source=sps_pdf_search_source($site,$relative);
        if (!$source) return '';
        $path=sps_pdf_search_dir($site).'/'.$source['key'].'.txt';
        if (is_link($path) || !is_file($path) || filesize($path)>2097152) return '';
        $text=file_get_contents($path);
        return is_string($text) && preg_match('//u',$text) ? $text : '';
    } catch (Throwable $error) {return '';}
}
function sps_pdf_search_binary(): ?string {
    foreach (['/usr/bin/pdftotext','/usr/local/bin/pdftotext'] as $path)
        if (is_file($path) && is_executable($path)) return $path;
    return null;
}
function sps_pdf_search_extract(string $path,string $binary,float $timeout=30.0): ?string {
    if (PHP_SAPI!=='cli' || !function_exists('proc_open')) return null;
    // Fixed argv, no shell, no network, bounded time/output, no OCR.
    $process=proc_open([$binary,'-q','-enc','UTF-8','-nopgbrk',$path,'-'],
        [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','a']],$pipes);
    if (!is_resource($process)) return null;
    $out='';$ok=false;$exit=null;$start=hrtime(true);
    stream_set_blocking($pipes[1],false);
    try {
        // The child can close stdout before it exits. Do not call a blocking
        // proc_close until it has actually stopped, or the timeout fired.
        while (true) {
            if ((hrtime(true)-$start)/1e9>$timeout || strlen($out)>2097152) return null;
            if (!feof($pipes[1])) {
                $read=[$pipes[1]];$write=null;$except=null;
                $n=stream_select($read,$write,$except,0,50000);
                if ($n===false) return null;
                if ($n>0) {
                    $chunk=fread($pipes[1],65536);
                    if ($chunk===false) return null;
                    $out.=$chunk;
                }
            }
            $status=proc_get_status($process);
            if (!$status['running']) {
                if ($exit===null) $exit=$status['exitcode'];
                if (feof($pipes[1])) {$ok=true;break;}
            } elseif (feof($pipes[1])) usleep(20000);
        }
    } finally {
        fclose($pipes[1]);if (!$ok) proc_terminate($process,9);
        $closed=proc_close($process);
    }
    // PHP 8.2 can report -1 from proc_close after proc_get_status reaped it.
    $code=$exit!==null && $exit>=0?$exit:$closed;
    if ($code!==0 || strlen($out)>2097152 || !preg_match('//u',$out)) return null;
    return trim(preg_replace('/[\s\p{Z}]+/u',' ',str_replace("\0",'',$out)) ?? '');
}
function sps_pdf_search_prepare(string $site,string $relative,string $binary): string {
    if (PHP_SAPI!=='cli') throw new RuntimeException('Только CLI.');
    $source=sps_pdf_search_source($site,$relative);
    if (!$source || (new finfo(FILEINFO_MIME_TYPE))->file($source['path'])!=='application/pdf') return 'unsupported';
    $cache=sps_pdf_search_dir($site,true).'/'.$source['key'].'.txt';
    if (is_link($cache)) throw new RuntimeException('Недопустимый кеш PDF.');
    if (is_file($cache) && filesize($cache)<=2097152) return 'ready';
    $text=sps_pdf_search_extract($source['path'],$binary);
    if ($text===null) return 'failed';
    if (sps_pdf_search_source($site,$relative)!==$source) return 'changed';
    sps_storage_atomic($cache,$text);
    return $text===''?'no-text':'created';
}
