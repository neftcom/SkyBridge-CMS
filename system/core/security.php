<?php
// Pure policies: callers obtain transport and host from the server, never X-Forwarded-*.
function cms_security_admin_cookie(bool $https): string {
    return $https?'__Host-cms_admin':'cms_admin_local';
}
function cms_security_login_cookie(bool $https): string {
    return $https?'__Host-cms_admin_login':'cms_admin_login_local';
}
function cms_security_token_digest($token): ?string {
    return is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)?hash('sha256',$token):null;
}
function cms_security_token_match($cookie,$form): bool {
    return is_string($cookie)&&is_string($form)&&preg_match('/^[a-f0-9]{64}$/D',$cookie)===1&&hash_equals($cookie,$form);
}
// Credentials and transport are taken from the server, never API arguments.
function cms_security_user_csrf($token,string $origin): string {
    return is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)===1
        ?hash_hmac('sha256','cms-user-csrf:'.$origin,$token):'';
}
function cms_security_user_post(array $server,bool $https,string $origin,$token,$csrf): bool {
    $expected=cms_security_user_csrf($token,$origin);
    return $https&&($server['REQUEST_METHOD']??'')==='POST'&&str_starts_with($origin,'https://')
        &&cms_security_same_origin($server,$origin)&&$expected!==''&&is_string($csrf)&&hash_equals($expected,$csrf);
}
function cms_security_session_time(array $session,int $now,int $idle): bool {
    $created=$session['created']??null;$last=$session['last']??null;
    return $idle>0&&is_int($created)&&is_int($last)&&$created>0&&$created<=$last&&$last<=$now
        &&$now-$last<=$idle&&$now-$created<86400;
}
function cms_security_origin($url,bool $referer=false): ?string {
    if (!is_string($url)||preg_match('~[\x00-\x20\x7f\\\\]~',$url)||!preg_match('~^https?://~i',$url)) return null;
    $parts=parse_url($url);
    if (!is_array($parts)||!isset($parts['scheme'],$parts['host'])||isset($parts['user'])||isset($parts['pass'])) return null;
    if (!$referer&&(isset($parts['path'])||isset($parts['query'])||isset($parts['fragment']))) return null;
    $scheme=strtolower($parts['scheme']);$host=strtolower($parts['host']);
    if (str_starts_with($host,'[')&&str_ends_with($host,']')) {
        $ip=substr($host,1,-1);
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV6)) return null;
        $host='['.inet_ntop(inet_pton($ip)).']';
    } elseif (strlen($host)>253||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host)) return null;
    $default=$scheme==='https'?443:80;$port=$parts['port']??$default;
    if ($port<1||$port>65535) return null;
    return $scheme.'://'.$host.($port===$default?'':':'.$port);
}
function cms_security_same_origin(array $server,string $expected): bool {
    $expected=cms_security_origin($expected);
    if ($expected===null) return false;
    $fetch=$server['HTTP_SEC_FETCH_SITE']??null;
    if ($fetch!==null&&$fetch!=='same-origin') return false;
    if (array_key_exists('HTTP_ORIGIN',$server)) return cms_security_origin($server['HTTP_ORIGIN'])===$expected;
    if (array_key_exists('HTTP_REFERER',$server)) return cms_security_origin($server['HTTP_REFERER'],true)===$expected;
    return $fetch==='same-origin';
}
function cms_security_request_path(string $path): bool {
    if (preg_match('~%(?![0-9a-f]{2})|%(?:2f|5c|00|0[1-9a-f]|1[0-9a-f]|7f)~i',$path)) return false;
    $decoded=rawurldecode($path);
    if (!preg_match('//u',$decoded)||preg_match('~[\x00-\x1f\x7f\\\\]~',$decoded)||str_contains($decoded,'//')) return false;
    foreach(explode('/',$decoded) as $segment) {
        if ($segment==='.'||$segment==='..') return false;
        // Ambiguous nested encodings of separators, control bytes or dot segments
        // are never legitimate route components, even if an intermediary decodes again.
        $next=$segment;
        while (preg_match('/%[0-9a-f]{2}/i',$next)) {
            $next=rawurldecode($next);
            if ($next==='.'||$next==='..'||preg_match('~[/\\\\\x00-\x1f\x7f]~',$next)) return false;
        }
    }
    return true;
}
