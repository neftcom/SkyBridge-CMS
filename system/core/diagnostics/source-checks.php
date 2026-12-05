<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/format.php';
require_once __DIR__.'/integrity.php';

// CLI-only parser subprocesses. No shell, request paths, site execution,
// raw child output, private data or inherited application credentials.
function cms_diag_parser_binary(string $kind): ?string {
    if (PHP_SAPI!=='cli') return null;
    // CLI deployments may install Node outside the distribution paths.
    // Only the operator's absolute PATH directories are considered; no
    // request input or shell resolution is involved.
    $paths=$kind==='php'?[PHP_BINARY]:['/usr/bin/node','/usr/local/bin/node','/usr/bin/nodejs','/bin/node'];
    if ($kind==='js') foreach(explode(PATH_SEPARATOR,(string)getenv('PATH')) as $dir)
        if (str_starts_with($dir,'/')) $paths[]=rtrim($dir,'/').'/node';
    foreach($paths as $p) {
        $path=realpath($p);
        if ($path!==false&&is_file($path)&&is_executable($path)) return $path;
    }
    return null;
}
function cms_diag_parser_result(array $command,string $root): string {
    if (PHP_SAPI!=='cli'||!function_exists('proc_open')||!function_exists('proc_get_status')||!function_exists('proc_terminate')) return 'unavailable';
    $proc=null;$pipes=[];
    try {
        $proc=@proc_open($command,[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,$root,
            ['PATH'=>'/usr/bin:/bin','LANG'=>'C','LC_ALL'=>'C'],['bypass_shell'=>true]);
        if (!is_resource($proc)) return 'unavailable';
        fclose($pipes[0]);unset($pipes[0]);
        stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);
        $deadline=hrtime(true)+10000000000;
        while (true) {
            // Drain output without keeping any source text or error message.
            foreach($pipes as $pipe) fread($pipe,8192);
            $state=proc_get_status($proc);
            if (!$state['running']) return $state['exitcode']===0?'ok':($state['exitcode']<0?'unavailable':'error');
            if (hrtime(true)>=$deadline) {@proc_terminate($proc,9);return 'unavailable';}
            usleep(10000);
        }
    } catch(Throwable $e) {return 'unavailable';}
    finally {
        foreach($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        if (is_resource($proc)) {if (proc_get_status($proc)['running']) @proc_terminate($proc,9);@proc_close($proc);}
    }
}
// Static findings are review candidates, not a proof of browser compliance.
function cms_diag_browser_candidates(string $text): array {
    $patterns=[
        'inline_handlers'=>'~\bon[a-z][a-z0-9_-]*\s*=\s*["\x27]~i',
        'inline_scripts'=>'~<script\b(?![^>]*\bsrc\s*=)[^>]*>~i',
        'html_sinks'=>'~\.\s*(?:innerHTML|outerHTML|srcdoc)\s*=|\.\s*(?:insertAdjacentHTML|parseFromString|write|writeln)\s*\(~',
        'dynamic_code'=>'~\beval\s*\(|\b(?:new\s+)?Function\s*\(~',
        'script_urls'=>'~\bjavascript\s*:~i',
        'trusted_type_policies'=>'~\btrustedTypes\s*(?:\?\.|\.)\s*createPolicy\s*\(~'
    ];
    $out=[];
    foreach($patterns as $id=>$re) if (($n=preg_match_all($re,$text))>0) $out[$id]=$n;
    return $out;
}
function cms_diag_source_checks(string $root): array {
    $empty=['php_syntax'=>cms_diag_fact('unavailable'),'js_syntax'=>cms_diag_fact('unavailable'),'browser_source_candidates'=>cms_diag_fact('unavailable')];
    if (PHP_SAPI!=='cli'||realpath($root)!==$root||!is_dir($root)) return $empty;
    $sets=['php'=>['total'=>0,'checked'=>0,'failed'=>[],'unavailable'=>[]],'js'=>['total'=>0,'checked'=>0,'failed'=>[],'unavailable'=>[]]];
    $bins=['php'=>cms_diag_parser_binary('php'),'js'=>cms_diag_parser_binary('js')];
    $findings=[];$unreadable=[];$scanned=0;
    $members=array_keys(cms_diag_source_members($root));sort($members,SORT_STRING);
    foreach($members as $relative) {
        if (!cms_diag_inventory_path($relative)) continue;
        $ext=strtolower(pathinfo($relative,PATHINFO_EXTENSION));
        if (!in_array($ext,['php','phtml','dat','js','mjs','cjs','html','htm'],true)) continue;
        $path=$root.'/'.$relative;clearstatcache(true,$path);$before=@lstat($path);
        $kind=in_array($ext,['php','phtml','dat'],true)?'php':(in_array($ext,['js','mjs','cjs'],true)?'js':null);
        $safe=is_file($path)&&!is_link($path)&&realpath($path)===$path&&is_array($before)&&($before['mode']&0170000)===0100000;
        $text=$safe?@file_get_contents($path):false;
        if ($ext==='dat'&&is_string($text)&&!str_starts_with(ltrim($text), '<?php')) continue;
        clearstatcache(true,$path);$after=@lstat($path);
        if (!is_string($text)||!cms_diag_source_same_stat($before,$after)) {
            $unreadable[]=$relative;
            if ($kind!==null) {++$sets[$kind]['total'];$sets[$kind]['unavailable'][]=$relative;}
            continue;
        }
        ++$scanned;$candidates=cms_diag_browser_candidates($text);
        if ($candidates) $findings[$relative]=$candidates;
        unset($text);
        if ($kind===null) continue;
        ++$sets[$kind]['total'];$bin=$bins[$kind];
        $command=$kind==='php'?[$bin,'-n','-l',$path]:[$bin,'--check',$path];
        $result=$bin===null?'unavailable':cms_diag_parser_result($command,$root);
        clearstatcache(true,$path);
        if (!cms_diag_source_same_stat($before,@lstat($path))) $result='unavailable';
        if ($result==='unavailable') $sets[$kind]['unavailable'][]=$relative;
        else {++$sets[$kind]['checked'];if ($result==='error') $sets[$kind]['failed'][]=$relative;}
    }
    foreach($sets as $kind=>$v) $empty[$kind.'_syntax']=cms_diag_fact($v['failed']?'error':(!$v['total']||$v['unavailable']?'unavailable':'ok'),$v);
    $empty['browser_source_candidates']=cms_diag_fact($findings?'warning':'unavailable',[
        'scanned'=>$scanned,'files'=>$findings,'unreadable'=>$unreadable,'browser_verified'=>false
    ]);
    return $empty;
}
