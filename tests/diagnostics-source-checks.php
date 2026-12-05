<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/diagnostics/source-checks.php';
$root=sys_get_temp_dir().'/cms-source-checks-'.bin2hex(random_bytes(8));mkdir($root,0700);mkdir($root.'/system',0700);
$n=0;function ds_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Diagnostic source check failed.');++$n;}
try {
    file_put_contents($root.'/system/good.php','<?php echo 1;');
    file_put_contents($root.'/system/bad.dat','<?php function broken( {');
    file_put_contents($root.'/system/data.dat','{"key":"not PHP"}');
    file_put_contents($root.'/system/good.js','document.body.innerHTML = "<p>text</p>";');
    file_put_contents($root.'/system/bad.js','const x = ;');
    file_put_contents($root.'/system/page.html','<button onclick="doIt()">x</button><script>doIt()</script>');
    $r=cms_diag_source_checks($root);
    $p=$r['php_syntax'];$j=$r['js_syntax'];
    ds_check($p['value']['total']===2&&$p['value']['checked']===2&&$p['status']==='error'&&$p['value']['failed']===['system/bad.dat']);
    ds_check($j['value']['total']===2);
    if (cms_diag_parser_binary('js')!==null) ds_check($j['status']==='error'&&$j['value']['checked']===2&&$j['value']['failed']===['system/bad.js']);
    else ds_check($j['status']==='unavailable'&&count($j['value']['unavailable'])===2);
    $b=$r['browser_source_candidates'];ds_check($b['status']==='warning'&&!$b['value']['browser_verified']);
    ds_check($b['value']['files']['system/good.js']['html_sinks']===1&&$b['value']['files']['system/page.html']['inline_handlers']===1);
    ds_check(!str_contains(json_encode($r),'const x ='));
    $export=cms_diag_export_model('20261205120000-0000000000000000',['schema'=>1,'checked_at'=>1,'scope'=>'cli','facts'=>$r,'ai_status'=>'disabled','ai_summary'=>null,'ai_stamp'=>'not exported']);
    ds_check($export['schema']==='cms.diagnostic.report'&&!isset($export['ai_stamp'])&&$export['facts']===$r);
    try {cms_diag_export_model('../bad',[]);throw new LogicException('Invalid ID accepted');}catch(InvalidArgumentException $e){ds_check(true);}
} finally {
    foreach(new DirectoryIterator($root.'/system') as $f) if (!$f->isDot()) unlink($f->getPathname());
    rmdir($root.'/system');rmdir($root);
}
echo "PASS: $n diagnostic syntax, static browser candidates and report export checks.\n";
