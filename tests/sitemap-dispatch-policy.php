<?php
// Isolated policy fixture. Real provider URL validation, real policy and
// exact parameterized SQL; the public reader and PDO results are test doubles.
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/modules/sitemap/providers.php';
require dirname(__DIR__).'/modules/sitemap/dispatch-policy.php';
class SitemapPolicyPDO extends PDO {public function __construct() {}}
class SitemapPolicyStatement extends PDOStatement {
    public function __construct(private bool $known) {}
    public function fetchColumn(int $column=0): mixed {return $this->known?1:false;}
}
function mod_sitemap__scope(string $provider,string $origin): string {
    mod_sitemap__property($provider,$origin);
    return hash('sha256',$provider."\0".$origin);
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {
    global $queries,$checkpoint,$automatic,$manual;
    if (!str_contains($sql,'mod_sitemap__indexnow_catalog WHERE scope=? AND url=?')||
        !str_contains($sql,"source='automatic' AND target_url=? LIMIT 1")||
        count($args)!==4||$args[0]!==$args[2]||$args[1]!==$args[3])
        throw new LogicException('Wrong proof query.');
    ++$queries;
    return new SitemapPolicyStatement(isset($checkpoint[$args[0]][$args[1]])||isset($automatic[$args[0]][$args[1]]));
}
function mod_sitemap__public_target(PDO $db,string $origin,string $target): void {
    global $reads,$live;
    ++$reads;
    if (!isset($live[$origin][$target])) throw new DomainException('URL is not in the current public catalog.');
}
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function denied(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){ck(true,'rejected');return;}throw new LogicException('Unexpected acceptance');}
$db=new SitemapPolicyPDO();$o='https://example.test';$other='https://other.example.test';
$scope=mod_sitemap__scope('indexnow',$o);$otherScope=mod_sitemap__scope('indexnow',$other);
$queries=$reads=0;
$checkpoint=[$scope=>[$o.'/known'=>true]];
$automatic=[$scope=>[$o.'/removed'=>true],$otherScope=>[$o.'/foreign-proof'=>true]];
$manual=[$scope=>[$o.'/private?token=fixture'=>true]];
$live=[$o=>[$o.'/new'=>true]];
$check=static fn(string $url)=>mod_sitemap__notification_target($db,$o,$url);
$check($o.'/known');ck($queries===1&&$reads===0,'checkpoint uses exact scope without full catalogue');
$check($o.'/removed');ck($queries===2&&$reads===0,'automatic receipt proves removed address');
$check($o.'/new');ck($queries===3&&$reads===1,'new live public address allowed');
unset($live[$o][$o.'/new']);denied(fn()=>$check($o.'/new'));
denied(fn()=>$check($o.'/private?token=fixture'));
denied(fn()=>$check($o.'/foreign-proof'));
denied(fn()=>$check($other.'/known'));
denied(fn()=>$check($o.'/known#fragment'));
ck($queries===6&&$reads===4,'malformed and foreign addresses stop before proof lookup');
foreach(['submit','monitor','inspect','notify'] as $action) {
    foreach(['quota','authorization','rejected'] as $state) ck(mod_sitemap__backoff_result($action,$state),'known failure backoff');
    foreach(['unknown','accepted','observed','unchanged','cancelled','not_found','partial'] as $state)
        ck(!mod_sitemap__backoff_result($action,$state),'no unsafe retry');
    ck(mod_sitemap__backoff_result($action,'unavailable')===($action==='submit'),'only safe submit prerequisite resets fingerprint');
}
echo "PASS: $n sitemap dispatch policy, public provenance and backoff checks.\n";
