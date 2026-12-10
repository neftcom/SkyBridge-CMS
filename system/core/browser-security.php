<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/security.php';
// Closed, opt-in observation profile. It is not an enforcement decision.
function cms_browser_security_candidate($mode,string $surface,bool $https,string $origin,string $primary): ?string {
    if (!in_array($surface,['public','admin'],true)||!in_array($mode,[$surface,'both'],true)||
        !$https||!str_starts_with($origin,'https://')||cms_security_origin($origin)!==$origin||$origin!==$primary) return null;
    return "base-uri 'self'; object-src 'none'; script-src 'self'; script-src-attr 'none'; require-trusted-types-for 'script'; trusted-types 'none'";
}
// Do not replace an existing enforcement or report-only header. No report
// receiver or external destination is enabled at this stage.
function cms_browser_security_observe(string $surface): void {
    $mode=getenv('CMS_BROWSER_SECURITY_REPORT_ONLY');
    if (!in_array($mode,['public','admin','both'],true)||headers_sent()||
        !defined('HTTPS')||!HTTPS||!function_exists('cms_current_origin')||!function_exists('cms_primary_origin')) return;
    $policy=cms_browser_security_candidate($mode,$surface,HTTPS,cms_current_origin(),cms_primary_origin());
    if ($policy!==null) header('Content-Security-Policy-Report-Only: '.$policy,false);
}
// Observe explicit declarations, not proof of enforcement. The first
// occurrence of a directive per serialized policy is authoritative.
function cms_browser_security_tt_declared(string $header): bool {
    foreach(explode(',',$header) as $policy) {
        foreach(explode(';',$policy) as $directive) {
            $tokens=preg_split('/[ \t]+/',trim($directive),-1,PREG_SPLIT_NO_EMPTY);
            if (!$tokens||strtolower($tokens[0])!=='require-trusted-types-for') continue;
            if (in_array("'script'",array_slice($tokens,1),true)) return true;
            break;
        }
    }
    return false;
}
function cms_browser_security_header_facts(array $headers): array {
    $enforced=is_string($headers['content-security-policy']??null)?$headers['content-security-policy']:'';
    $report=is_string($headers['content-security-policy-report-only']??null)?$headers['content-security-policy-report-only']:'';
    return ['csp_present'=>trim($enforced)!=='','csp_report_only'=>trim($report)!=='',
        'trusted_types_declared'=>cms_browser_security_tt_declared($enforced),
        'trusted_types_report_only'=>cms_browser_security_tt_declared($report)];
}
