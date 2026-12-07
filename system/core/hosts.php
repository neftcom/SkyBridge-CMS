<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/locale.php';
require_once dirname(__DIR__).'/site-origin.php';
function cms_host_origin(string $host,string $scheme='https'): string {
    if (!in_array($scheme,['https','http'],true) || !preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?(?::[0-9]{1,5})?$/iD',$host))
        throw new InvalidArgumentException('Invalid host.');
    $parts=parse_url($scheme.'://'.$host);
    $name=strtolower($parts['host'] ?? '');
    if (strlen($name)>253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$name))
        throw new InvalidArgumentException('Invalid host name.');
    $port=$parts['port'] ?? ($scheme==='https'?443:80);
    if ($port<1 || $port>65535) throw new InvalidArgumentException('Invalid port.');
    return $scheme.'://'.$name.($port===($scheme==='https'?443:80)?'':':'.$port);
}
function cms_origin_normalize(string $origin): string {
    if (!preg_match('~^(https?)://([^/]+)$~iD',rtrim($origin,'/'),$m)) throw new InvalidArgumentException('Invalid origin.');
    return cms_host_origin($m[2],strtolower($m[1]));
}
function cms_primary_origin(): string {return cms_origin_normalize(sps_site_origin_from_server());}
function cms_current_origin(): string {return $GLOBALS['cms_host']['origin'] ?? cms_primary_origin();}
function cms_host_is_subdomain(string $origin,string $primary): bool {
    $candidate=parse_url(cms_origin_normalize($origin));$base=parse_url(cms_origin_normalize($primary));
    return $candidate['scheme']==='https' && $base['scheme']==='https'
        && ($candidate['port'] ?? 443)===($base['port'] ?? 443)
        && $candidate['host']!==$base['host'] && str_ends_with($candidate['host'],'.'.$base['host']);
}
function cms_host_resolve(string $origin,string $primary,array $aliases): ?array {
    $origin=cms_origin_normalize($origin);$primary=cms_origin_normalize($primary);
    if ($origin===$primary) return ['origin'=>$origin,'locale'=>null,'home_uid'=>'','primary'=>true];
    // Only explicit HTTPS registrations are authoritative, including independent domains.
    if (!str_starts_with($origin,'https://')||!str_starts_with($primary,'https://')) return null;
    $row=$aliases[$origin] ?? null;
    return $row===null?null:array_replace($row,['origin'=>$origin,'primary'=>false]);
}
// Registered, currently routed hosts share the same predicate in HTTP,
// admin catalogues and background public-document reads.
function cms_active_host_rows(PDO $db,?string $origin=null): array {
    require_once __DIR__.'/site-section-routes.php';
    $sql='SELECT h.origin,h.locale,h.home_uid FROM core_site_hosts h WHERE (
        EXISTS(SELECT 1 FROM core_pages p WHERE p.uid=h.home_uid AND p.access=1 AND p.published=1 AND '.cms_site_section_active_sql('p',false,$db).')
        OR EXISTS(SELECT 1 FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
          WHERE s.host_origin=h.origin AND p.access IN (1,2) AND p.published=1 AND '.cms_site_section_has_instance_sql(false,$db).' AND '.cms_content_page_active_sql('p',$db).'))';
    if ($origin!==null) $sql.=' AND h.origin=?';
    $out=[];foreach(cms_query($db,$sql.' ORDER BY h.origin',$origin===null?[]:[$origin]) as $r) $out[$r['origin']]=$r;
    return $out;
}
function cms_active_site_hosts(PDO $db): array {
    $primary=cms_primary_origin();$out=[$primary=>cms_host_resolve($primary,$primary,[])];
    if (sps_site_origin_configured()!=='') foreach(cms_active_host_rows($db) as $origin=>$row) {
        $resolved=cms_host_resolve($origin,$primary,[$origin=>$row]);
        if ($resolved!==null) $out[$origin]=$resolved;
    }
    return $out;
}
// No HTTP request may inject a host into a cross-origin document read.
// Trusted owner/worker callers use an exact active origin; restore the
// request context even on failure. Public catalogues ignore account cookies.
function cms_with_public_host(PDO $db,string $origin,callable $read): mixed {
    if (!$db->inTransaction()||$db!==cms_db()) throw new LogicException('Local public snapshot required.');
    $origin=cms_origin_normalize($origin);$primary=cms_primary_origin();
    $aliases=$origin!==$primary&&sps_site_origin_configured()!==''?cms_active_host_rows($db,$origin):[];
    $row=cms_host_resolve($origin,$primary,$aliases);
    if ($row===null) throw new DomainException('Site origin unavailable.');
    if ($row['locale']!==null) $row['locale']=cms_language($row['locale']);
    require_once __DIR__.'/owner.php';
    // Worker CLI has no browser Config object. Use only the site settings
    // of this snapshot (no credential columns) and restore the old context.
    $config=(object)array_replace(json_decode(cms_store_defaults()['@core/config.dat'],true,32,JSON_THROW_ON_ERROR),cms_site_settings_read($db));
    $had=array_key_exists('cms_host',$GLOBALS);$old=$GLOBALS['cms_host']??null;
    $hadConfig=array_key_exists('Config',$GLOBALS);$oldConfig=$GLOBALS['Config']??null;
    $langSet=array_key_exists('lang',$_GET);$lang=$_GET['lang']??null;
    $GLOBALS['cms_host']=$row+['primary_origin'=>$primary];$GLOBALS['Config']=$config;unset($_GET['lang']);
    try {return $read($db);}
    finally {
        if ($had) $GLOBALS['cms_host']=$old;else unset($GLOBALS['cms_host']);
        if ($hadConfig) $GLOBALS['Config']=$oldConfig;else unset($GLOBALS['Config']);
        if ($langSet) $_GET['lang']=$lang;else unset($_GET['lang']);
    }
}
function cms_request_host(?callable $denied=null): void {
    if (isset($GLOBALS['cms_host'])) return;
    $https=strcasecmp((string)($_SERVER['HTTPS'] ?? ''),'on')===0 || (string)($_SERVER['SERVER_PORT'] ?? '')==='443';
    $scheme=$https?'https':'http';
    $configured=sps_site_origin_configured();
    // Before first setup, trust only the host supplied by the deployment's
    // virtual host. After setup the stored primary origin is authoritative.
    $primary=cms_origin_normalize(sps_site_origin_from_server(null,$configured));
    if (!is_string($_SERVER['HTTP_HOST'] ?? null)) throw new InvalidArgumentException('Missing Host.');
    $actual=cms_host_origin($_SERVER['HTTP_HOST'],$scheme);
    $candidate=$actual;
    if (!$https && str_starts_with($primary,'https://')) $candidate='https://'.substr($actual,7);
    $aliases=[];
    if ($candidate!==$primary && $configured!=='' && str_starts_with($candidate,'https://') && cms_db_exists()) {
        $aliases=cms_active_host_rows(cms_db(),$candidate);
    }
    $row=cms_host_resolve($candidate,$primary,$aliases);
    if ($row===null) {if($denied!==null) {$denied();exit;}http_response_code(421);header('Cache-Control: no-store');exit('Unknown site host.');}
    if ($row['locale']!==null) $row['locale']=cms_language($row['locale']);
    $GLOBALS['cms_host']=$row+['primary_origin'=>$primary];
}
function cms_host_save(string $origin,string $locale,string $uid,int $revision): void {
    $origin=cms_origin_normalize($origin);$primary=sps_site_origin_configured();
    if ($primary==='' || !str_starts_with($origin,'https://') || $origin===cms_origin_normalize($primary) || !preg_match('/^[a-f0-9]{32}$/D',$uid))
        throw new InvalidArgumentException('Register a distinct HTTPS host and select a published page.');
    require_once __DIR__.'/translations.php';
    $locale=cms_language($locale);
    $db=cms_db();
    cms_transaction($db,static function(PDO $db) use($uid,$origin,$locale,$revision) {
        if (cms_query($db,'SELECT 1 FROM core_site_sections WHERE page_uid=? OR host_origin=?',[$uid,$origin])->fetchColumn()!==false)
            throw new DomainException('Use the site builder for managed sections.');
        require_once __DIR__.'/site-section-routes.php';
        if (!cms_query($db,'SELECT 1 FROM core_pages p WHERE p.uid=? AND p.access=1 AND p.published=1 AND '.cms_content_page_active_sql('p',$db),[$uid])->fetchColumn())
            throw new InvalidArgumentException('Select a published homepage.');
        if ($revision===0) cms_query($db,'INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES(?,?,?)',[$origin,$locale,$uid]);
        else if (cms_query($db,'UPDATE core_site_hosts SET locale=?,home_uid=?,revision=revision+1 WHERE origin=? AND revision=?',[$locale,$uid,$origin,$revision])->rowCount()!==1)
            throw new DomainException('Host settings changed.');
    });
}
function cms_host_delete(string $origin,int $revision): void {
    $origin=cms_origin_normalize($origin);$db=cms_db();
    cms_transaction($db,static function(PDO $db) use($origin,$revision) {
        if (cms_query($db,'SELECT 1 FROM core_site_sections WHERE host_origin=?',[$origin])->fetchColumn()!==false)
            throw new DomainException('Use the site builder for managed sections.');
        if (cms_query($db,'DELETE FROM core_site_hosts WHERE origin=? AND revision=?',[$origin,$revision])->rowCount()!==1)
            throw new DomainException('Host settings changed.');
        cms_session_revoke($db,'origin',[$origin]);
        require_once __DIR__.'/account-challenges.php';
        cms_account_challenge_revoke_inside($db,'origin',$origin);
    });
}
