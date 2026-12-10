<?php
// SPDX-License-Identifier: MIT
// Common bounded CLI pipe reader for reviewed local PDF adapters.
function cms_pdf_process_output(array $argv,int $limit,float $timeout,?array $env=null): ?string {
    if (PHP_SAPI!=='cli' || !function_exists('proc_open')) return null;
    // Trusted fixed argv only. No shell or browser-supplied executable.
    $process=@proc_open($argv,
        [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','a']],$pipes,null,$env);
    if (!is_resource($process)) return null;
    $out='';$ok=false;$exit=null;$start=hrtime(true);
    stream_set_blocking($pipes[1],false);
    try {
        // The child can close stdout before it exits. Do not call a blocking
        // proc_close until it has actually stopped, or the timeout fired.
        while (true) {
            if ((hrtime(true)-$start)/1e9>$timeout || strlen($out)>$limit) return null;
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
    if ($code!==0 || strlen($out)>$limit) return null;
    return $out;
}
