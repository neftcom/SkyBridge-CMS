<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
define('DR',dirname(__DIR__,2));
require DR.'/system/storage/pdf-search.php';
require DR.'/system/storage/media-access.php';
try {
    $action=$argv[1] ?? '--status';
    if (count($argv)>2 || !in_array($action,['--status','--build','--clear'],true))
        throw new InvalidArgumentException('search-pdf.php [--status|--build|--clear]');
    $dir=sps_pdf_search_dir(DR,$action!=='--status');
    $counts=[];
    if ($action!=='--status') {
        $lockPath=$dir.'/write.lock';
        if (is_link($lockPath) || !($lock=fopen($lockPath,'c')) || !flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Кеш занят.');
        try {
            if ($action==='--clear') {
                foreach(glob($dir.'/*.txt') ?: [] as $file)
                    if (!is_link($file) && preg_match('/^[a-f0-9]{64}\.txt$/D',basename($file)) && !unlink($file))
                        throw new RuntimeException('Не удалось очистить кеш.');
            } else {
                $binary=sps_pdf_search_binary();
                if (!$binary || !function_exists('proc_open')) throw new RuntimeException('Установите pdftotext (poppler-utils) и разрешите CLI proc_open.');
                $root=sps_media_root();
                foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $entry) {
                    if (!$entry->isFile() || $entry->isLink() || strtolower($entry->getExtension())!=='pdf') continue;
                    $relative=substr($entry->getPathname(),strlen($root)+1);
                    // Never include a hidden document or unreferenced controlled upload.
                    if (!sps_media_access(DR,$relative)['allowed']) {$counts['hidden']=($counts['hidden'] ?? 0)+1;continue;}
                    $state=sps_pdf_search_prepare(DR,$relative,$binary);$counts[$state]=($counts[$state] ?? 0)+1;
                }
            }
        } finally {fclose($lock);}
    }
    $files=glob($dir.'/*.txt') ?: [];
    echo json_encode(['pdftotext'=>sps_pdf_search_binary()!==null,'cached'=>count($files),'states'=>$counts],JSON_THROW_ON_ERROR),PHP_EOL;
} catch(Throwable $error) {fwrite(STDERR,$error->getMessage().PHP_EOL);exit(1);}
