<?php
require_once __DIR__.'/state.php';
// Compute changes against delivery checkpoints; persist both the queued
// notifications and the checkpoint in one transaction. No network here.
function mod_sitemap__indexnow_scan(PDO $db,array $c,int $now,?iterable $rows=null): int {
    if (!$db->inTransaction()||$c['provider']!=='indexnow'||!(int)$c['enabled']||(int)$c['submit_seconds']<=0)
        throw new LogicException('IndexNow scan requires an enabled connection and transaction.');
    mod_sitemap__registered($db,$c['origin']);
    mod_sitemap__secrets('indexnow',cms_private_connection_read($db,'sitemap',$c['scope']));
    if ($rows===null) return cms_with_public_host($db,$c['origin'],static fn(PDO $db)=>mod_sitemap__indexnow_scan($db,$c,$now,cms_public_address_rows()));
    $old=[];foreach(cms_query($db,'SELECT url,fingerprint FROM mod_sitemap__indexnow_catalog WHERE scope=?',[$c['scope']]) as $r) $old[$r['url']]=$r['fingerprint'];
    $seen=[];$n=0;$initialized=$c['attempted_hash']!=='';
    $enqueue=static function(string $url)use($db,$c,$now,&$n,$initialized): void {
        if ($initialized&&mod_sitemap__insert_attempt($db,$c,'notify','automatic',bin2hex(random_bytes(16)),$now,$url)) ++$n;
    };
    foreach($rows as $r) {
        $url=mod_sitemap__target($c['origin'],$r['url']);
        if (isset($seen[$url])) continue;
        $hash=hash('sha256',mod_sitemap__json([(int)$r['modified'],(string)$r['title'],(bool)$r['child']]));
        $seen[$url]=$hash;
        if (!isset($old[$url])||!hash_equals($old[$url],$hash)) {
            $enqueue($url);
            cms_query($db,'INSERT INTO mod_sitemap__indexnow_catalog(scope,url,fingerprint) VALUES(?,?,?) ON CONFLICT(scope,url) DO UPDATE SET fingerprint=excluded.fingerprint',[$c['scope'],$url,$hash]);
        }
        unset($old[$url]);
    }
    foreach($old as $url=>$_) {
        $enqueue($url); // URL was public previously; a deletion is a notification too.
        cms_query($db,'DELETE FROM mod_sitemap__indexnow_catalog WHERE scope=? AND url=?',[$c['scope'],$url]);
    }
    ksort($seen,SORT_STRING);
    $generation=cms_module_event_inbox($db,'sitemap')['public.catalog.changed']['generation'];
    $seconds=(int)$c['submit_seconds'];$due=min(PHP_INT_MAX-$seconds,$now)+$seconds;
    if (cms_query($db,'UPDATE mod_sitemap__connections SET attempted_hash=?,catalog_seen=?,submit_due=? WHERE scope=? AND revision=?',
        [hash('sha256',mod_sitemap__json($seen)),$generation,$due,$c['scope'],(int)$c['revision']])->rowCount()!==1) throw new DomainException('IndexNow connection changed.');
    return $n;
}
// Verification is intentionally public only for this exact configured key and origin.
function mod_sitemap__indexnow_key(PDO $db,string $origin): ?string {
    if (!cms_module_installed($db,'sitemap')) return null;
    try {mod_sitemap__registered($db,$origin);$scope=mod_sitemap__scope('indexnow',$origin);}
    catch(InvalidArgumentException|DomainException $e) {return null;}
    $c=mod_sitemap__connection($db,$scope);
    if (!$c||!(int)$c['enabled']) return null;
    try {return mod_sitemap__secrets('indexnow',cms_private_connection_read($db,'sitemap',$scope))['key'];}
    catch(InvalidArgumentException $e) {return null;}
}
function mod_sitemap__indexnow_key_response(?PDO $db,string $origin,string $candidate): array {
    if ($db===null||!$db->inTransaction()||!preg_match('/^[a-f0-9]{32}$/D',$candidate)) return ['status'=>404,'body'=>''];
    $key=mod_sitemap__indexnow_key($db,$origin);
    return $key!==null&&hash_equals($key,$candidate)?['status'=>200,'body'=>$key]:['status'=>404,'body'=>''];
}
function mod_sitemap__indexnow_counts(PDO $db,string $origin): array {
    $scope=mod_sitemap__scope('indexnow',$origin);
    $state=cms_database_json_text_sql($db,'result_json','state',true);
    return cms_query($db,"SELECT count(CASE WHEN $state='accepted' THEN 1 END) AS accepted,
        count(CASE WHEN $state IN ('rejected','authorization','quota') THEN 1 END) AS rejected,
        max(completed_at) AS latest_at FROM mod_sitemap__attempts WHERE scope=? AND action='notify' AND state='done' AND history_hidden=0",[$scope])->fetch();
}
