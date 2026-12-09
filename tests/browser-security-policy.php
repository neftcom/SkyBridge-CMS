<?php
if (PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/core/browser-security.php';
$n=0;function bs_check(bool $ok): void {global $n;if (!$ok) throw new RuntimeException('Browser security check '.($n+1));++$n;}
$o='https://example.test';$candidate=cms_browser_security_candidate('both','public',true,$o,$o);
if (($argv[1]??null)==='--candidate') {echo $candidate;exit;}
bs_check(is_string($candidate)&&str_contains($candidate,"script-src 'self'"));
bs_check(str_contains($candidate,"script-src-attr 'none'")&&str_contains($candidate,"trusted-types 'none'"));
bs_check(!preg_match('/unsafe-inline|unsafe-eval|report-uri|report-to|https?:|default-src/',$candidate));
foreach(['public','admin'] as $s) {
    bs_check(cms_browser_security_candidate($s,$s,true,$o,$o)===$candidate);
    bs_check(cms_browser_security_candidate('both',$s,true,$o,$o)===$candidate);
    bs_check(cms_browser_security_candidate($s==='public'?'admin':'public',$s,true,$o,$o)===null);
    foreach([false,null,'','0','1','off','all','public,admin',1] as $mode) bs_check(cms_browser_security_candidate($mode,$s,true,$o,$o)===null);
    bs_check(cms_browser_security_candidate('both',$s,false,$o,$o)===null);
    foreach(['http://example.test','https://example.test:443','https://alias.example.test','https://example.test/path'] as $other)
        bs_check(cms_browser_security_candidate('both',$s,true,$other,$o)===null);
}
bs_check(cms_browser_security_candidate('both','api',true,$o,$o)===null);
$flags=cms_browser_security_header_facts(['content-security-policy'=>"object-src 'none'",'content-security-policy-report-only'=>$candidate,'cookie'=>'SECRET']);
bs_check($flags===['csp_present'=>true,'csp_report_only'=>true,'trusted_types_declared'=>false,'trusted_types_report_only'=>true]);
bs_check(cms_browser_security_header_facts(['content-security-policy'=>$candidate])===['csp_present'=>true,'csp_report_only'=>false,'trusted_types_declared'=>true,'trusted_types_report_only'=>false]);
bs_check(cms_browser_security_header_facts([])===array_fill_keys(array_keys($flags),false));
bs_check(cms_browser_security_tt_declared("script-src 'self', require-trusted-types-for 'script'"));
bs_check(!cms_browser_security_tt_declared("require-trusted-types-for bogus; require-trusted-types-for 'script'"));
bs_check(cms_browser_security_tt_declared("REQUIRE-TRUSTED-TYPES-FOR 'script'"));
bs_check(!cms_browser_security_tt_declared("x-require-trusted-types-for 'script'; report-uri https://example.test/secret"));
bs_check(!cms_browser_security_tt_declared("require-trusted-types-for 'script'x"));
bs_check(!str_contains(json_encode($flags),'SECRET'));
echo "PASS: $n browser security policy checks.\n";
