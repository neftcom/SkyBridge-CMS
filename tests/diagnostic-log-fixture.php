<?php
// Only a test may redirect the intentional diagnostic messages it provokes.
// The production logger and strict stderr gate are unchanged. Restore INI
// state and report unexpected lines even if a test exits before assertion.
function fixture_diagnostic_log(array $expected): Closure {
    $path=tempnam(sys_get_temp_dir(),'cms-fixture-log-');
    if ($path===false) throw new RuntimeException('Cannot stage fixture log.');
    $oldLog=ini_set('error_log',$path);$oldErrors=ini_set('log_errors','1');
    if ($oldLog===false||$oldErrors===false) {unlink($path);throw new RuntimeException('Cannot configure fixture log.');}
    $done=false;
    $finish=static function() use($path,$oldLog,$oldErrors,$expected,&$done): void {
        if ($done) return;
        $done=true;
        ini_set('error_log',$oldLog);ini_set('log_errors',$oldErrors);
        $lines=file($path,FILE_IGNORE_NEW_LINES);unlink($path);
        $actual=is_array($lines)?array_map(static fn(string $line): string=>preg_replace('/^\[[^\]\r\n]+\] /','',$line),$lines):null;
        if ($actual!==$expected) throw new LogicException('Unexpected fixture diagnostics: '.json_encode($actual,JSON_INVALID_UTF8_SUBSTITUTE));
    };
    register_shutdown_function(static function() use($finish,&$done): void {
        if ($done) return;
        try {$finish();}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");}
    });
    return $finish;
}
