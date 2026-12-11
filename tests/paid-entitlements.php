<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/service-trial-store.php';
$n=0;
function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function denied(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException|PDOException $e){ck(true,'rejected');return;}throw new RuntimeException('Invalid operation accepted.');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STRINGIFY_FETCHES=>false]);
$db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;CREATE TABLE core_accounts(id INTEGER PRIMARY KEY AUTOINCREMENT,email_checked INTEGER NOT NULL,banned_until INTEGER NOT NULL);CREATE TABLE core_site_owner(singleton INTEGER PRIMARY KEY CHECK(singleton=1),account_id INTEGER NOT NULL UNIQUE REFERENCES core_accounts(id));CREATE TABLE core_records(revision INTEGER NOT NULL);INSERT INTO core_accounts VALUES (1,1,0),(2,1,0),(3,0,0),(4,1,0);INSERT INTO core_site_owner(singleton,account_id) VALUES(1,4)');
$db->exec("CREATE TABLE core_group_records(kind TEXT,group_id TEXT,state TEXT,site_group_id TEXT GENERATED ALWAYS AS(CASE WHEN kind='site' THEN group_id END) STORED UNIQUE,PRIMARY KEY(kind,group_id));
    CREATE TABLE core_group_memberships(kind TEXT,group_id TEXT,account_id INTEGER,state TEXT,PRIMARY KEY(kind,group_id,account_id),FOREIGN KEY(kind,group_id) REFERENCES core_group_records(kind,group_id) ON DELETE CASCADE)");
$db->exec(file_get_contents(dirname(__DIR__).'/system/core/paid-entitlements.sql'));
$now=time();$o='https://example.test';$s=str_repeat('a',32);$resource=['kind'=>'module.consultation','id'=>'consultation-1'];$other=['kind'=>'module.consultation','id'=>'consultation-2'];
$terms=['service_id'=>$s,'revision'=>1,'title'=>'Consultation','currency'=>'RUB','amount_minor'=>12345,'access_mode'=>'once','duration_seconds'=>0,'units'=>1];
$id=static fn(int $i): string=>sprintf('%032x',$i);
$settle=static function(int $i,array $changes=[],int $actor=1,?array $r=null,?int $paid=null)use($terms,$o,$resource,$now): array {return ['quote'=>cms_paid_quote_snapshot(array_replace($terms,$changes),$actor,$o),'resource'=>$r??$resource,'receipt_sha256'=>sprintf('%064x',$i),'paid_at'=>$paid??$now];};
$acl=true;$authorize=static function(PDO $d,int $actor,string $origin,string $service,array $r)use(&$acl,$db,$s,$o,$resource): bool {return $acl&&$d===$db&&$origin===$o&&$service===$s&&$r===$resource;};
$db->beginTransaction();
$fulfill=static fn(int $i,array $v,int $at=0)=>cms_paid_fulfill_inside($db,$id($i),static fn()=>$v,$at?:$now);
$allowed=static fn(int $actor=1,?array $r=null,int $at=0)=>cms_paid_access_allowed($db,$actor,$o,$s,$r??$resource,$authorize,$at?:$now);
$use=static fn(int $i,int $at=0)=>cms_paid_use_inside($db,1,$o,$s,$resource,$id($i),$authorize,$at?:$now);
ck(!$allowed(),'no grant');
denied(fn()=>cms_paid_fulfill_inside($db,$id(1),static fn()=>null,$now));
denied(fn()=>$fulfill(1,$settle(1,[],1,null,$now+1)));
ck($fulfill(1,$settle(1))===$id(1),'verified settlement');
ck($fulfill(1,$settle(1))===$id(1),'idempotent settlement');
denied(fn()=>$fulfill(2,$settle(1)));
denied(fn()=>$fulfill(1,$settle(2)));
denied(fn()=>$fulfill(1,$settle(1,[],1,$other)));
ck($allowed()&&!$allowed(2)&&!$allowed(1,$other),'scope');
$acl=false;ck(!$allowed(),'ACL intersection');denied(fn()=>$use(101));$acl=true;
$db->exec('UPDATE core_accounts SET banned_until=9223372036854775807 WHERE id=1');ck(!$allowed(),'ban');$db->exec('UPDATE core_accounts SET banned_until=0 WHERE id=1');
ck(!$use(101)['replayed']&&!$allowed(),'single use');
ck($use(101)['replayed'],'usage replay');
denied(fn()=>$use(102));
ck($fulfill(1,$settle(1))===$id(1)&&!$allowed(),'settlement replay no recharge');
$fulfill(2,$settle(2,['access_mode'=>'timed','duration_seconds'=>5,'units'=>0]));
ck($allowed(1,null,$now+4)&&!$allowed(1,null,$now+5),'exclusive expiry');
$fulfill(3,$settle(3,['access_mode'=>'metered','units'=>2],1,null,$now));
ck(!$use(102,$now+5)['replayed']&&$allowed(1,null,$now+5),'meter debit');
ck(!$use(103,$now+5)['replayed']&&!$allowed(1,null,$now+5),'meter exhausted');
$fulfill(4,$settle(4,['access_mode'=>'unlimited','units'=>0]));
ck(!$use(104)['replayed']&&!$use(105)['replayed']&&$allowed(),'unlimited');
$reason='refund';$receipt=str_repeat('f',64);
denied(fn()=>cms_paid_revoke_inside($db,$id(4),$reason,$receipt,static fn()=>false,$now));
cms_paid_revoke_inside($db,$id(4),$reason,$receipt,static fn()=>true,$now);
cms_paid_revoke_inside($db,$id(4),$reason,$receipt,static fn()=>true,$now);
ck(!$allowed(1,null,$now+5),'terminal revocation');
denied(fn()=>cms_paid_revoke_inside($db,$id(4),'dispute',$receipt,static fn()=>true,$now));
ck($fulfill(4,$settle(4,['access_mode'=>'unlimited','units'=>0]))===$id(4)&&!$allowed(1,null,$now+5),'replay not resurrection');
$fulfill(5,$settle(5,[],4));ck(!$allowed(4),'owner excluded');
$fulfill(6,$settle(6,[],3));ck(!$allowed(3),'unverified account excluded');
$fulfill(7,$settle(7,[],1,null,$now+5),$now+5);
ck($allowed(1,null,$now+5),'independent renewal');
$db->commit();
$db->beginTransaction();ck(!$use(106,$now+5)['replayed'],'tentative debit');$db->rollBack();
$db->beginTransaction();ck($allowed(1,null,$now+5)&&!$use(106,$now+5)['replayed'],'rollback restores grant and request');
$db->exec('DELETE FROM core_accounts WHERE id=1');ck(!$allowed(1,null,$now+5),'deleted account loses access');
ck((int)$db->query('SELECT count(*) FROM core_paid_uses')->fetchColumn()===6,'history preserved');
ck((int)$db->query('SELECT count(*) FROM core_paid_entitlements WHERE account_id IS NULL')->fetchColumn()===5,'detached history');
$db->commit();
denied(fn()=>$allowed());echo "PASS: $n native paid entitlement checks.\n";

// The trial contract uses the existing real actor, membership and exact
// resource ACL. Fixture usage is server-owned test state, not a new DB
// grant or simulated payment settlement.
require_once dirname(__DIR__).'/system/core/service-trial.php';
$before=$n;
$db->exec("INSERT INTO core_accounts VALUES (5,1,0),(6,1,0);
    INSERT INTO core_group_records(kind,group_id,state) VALUES ('site','trial-users','active'),('project','trial-users','active');
    INSERT INTO core_group_memberships VALUES ('site','trial-users',2,'active'),('site','trial-users',5,'active'),
        ('project','trial-users',6,'active')");
$scope=[['service_id'=>$s,'resource'=>$resource],['service_id'=>$s,'resource'=>$other]];
$trial=['schema'=>1,'source'=>'administrative-trial','grant_id'=>$id(51),'revision'=>1,'issuer_account_id'=>4,'origin'=>$o,
    'principal'=>'site_group','account_id'=>0,'site_group_id'=>'trial-users','scope'=>$scope,
    'starts_at'=>$now,'expires_at'=>$now+60,'units_total'=>2];
$trial=cms_trial_terms($trial);$digest=cms_trial_terms_digest($trial);
ck(cms_trial_terms_digest(array_replace($trial,['scope'=>array_reverse($scope)]))===$digest,'canonical scope');
ck(cms_trial_terms_digest(array_replace($trial,['revision'=>2]))!==$digest,'revision bound');
ck(cms_trial_terms_digest(array_replace($trial,['issuer_account_id'=>5]))!==$digest,'issuer bound');
ck(cms_service_scope_contains($scope,$s,$resource)&&!cms_service_scope_contains($scope,str_repeat('b',32),$resource),'exact service scope');
foreach([['scope'=>[]],['scope'=>[$scope[0],$scope[0]]],['expires_at'=>$now],['expires_at'=>null,'units_total'=>0],
    ['units_total'=>-1],['source'=>'paid'],['receipt_sha256'=>str_repeat('a',64)],['account_id'=>2],
    ['origin'=>'http://example.test'],['principal'=>'project_group'],['site_group_id'=>'@public-features']] as $bad)
    denied(fn()=>cms_trial_terms(array_replace($trial,$bad)));
$usage=[2=>['terms_sha256'=>$digest,'account_id'=>2,'used'=>1,'revoked_at'=>null],
    5=>['terms_sha256'=>$digest,'account_id'=>5,'used'=>0,'revoked_at'=>null]];
$reader=static function(PDO $actual,string $grant,int $actor)use(&$usage,$db,$trial):?array {
    if($actual!==$db||$grant!==$trial['grant_id'])throw new LogicException('Wrong fixture grant.');
    return $usage[$actor]??null;
};
$preview=static fn(int $actor=2,int $at=0,?array $r=null)=>cms_trial_preview(
    $db,$trial,$actor,$o,$s,$r??$resource,$reader,$authorize,$at?:$now);
denied(fn()=>$preview());
$db->beginTransaction();
ck($preview()['units_left']===1&&$preview(5)['units_left']===2,'individual group allowances');
ck($preview(6)===null&&$preview(3)===null&&$preview(4)===null,'no project, unverified or owner grant');
ck($preview(2,$now-1)===null&&$preview(2,$now+60)===null,'exclusive lifetime');
ck($preview(2,$now,$other)===null,'resource ACL independently required');
$acl=false;ck($preview()===null,'live ACL denial');$acl=true;
$db->exec("UPDATE core_group_memberships SET state='invited' WHERE kind='site' AND account_id=2");
ck($preview()===null,'membership revocation');$db->exec("UPDATE core_group_memberships SET state='active' WHERE kind='site' AND account_id=2");
$db->exec("UPDATE core_group_records SET state='archived' WHERE kind='site'");
ck($preview()===null,'archived group denial');$db->exec("UPDATE core_group_records SET state='active' WHERE kind='site'");
$usage[2]['used']=2;ck($preview()===null&&$preview(5)['units_left']===2,'exhaustion isolated');
$usage[2]['used']=1;$usage[2]['revoked_at']=$now;ck($preview()===null,'revocation terminal in snapshot');
$usage[2]['revoked_at']=null;$usage[2]['account_id']=5;denied(fn()=>$preview());
$usage[2]['account_id']=2;$usage[2]['terms_sha256']=str_repeat('0',64);denied(fn()=>$preview());
$usage[2]['terms_sha256']=$digest;unset($usage[2]);ck($preview()===null,'missing durable account state is not free allowance');
$accountTrial=cms_trial_terms(array_replace($trial,['principal'=>'account','account_id'=>2,'site_group_id'=>'','units_total'=>0]));
$accountReader=static fn(PDO $db,string $grant,int $actor)=>['terms_sha256'=>cms_trial_terms_digest($accountTrial),'account_id'=>$actor,'used'=>0,'revoked_at'=>null];
ck(cms_trial_preview($db,$accountTrial,2,$o,$s,$resource,$accountReader,$authorize,$now)['units_left']===null,'time-only trial');
ck(cms_trial_preview($db,$accountTrial,5,$o,$s,$resource,$accountReader,$authorize,$now)===null,'exact account principal');
$db->commit();
echo 'SERVICE_TRIAL_POLICY=PASS checks='.($n-$before)."\n";

$db->beginTransaction();
$allowBoth=static fn(PDO $db,int $actor,string $origin,string $service,array $r):bool=>$origin===$o&&$service===$s&&in_array($r,[$resource,$other],true);
$approve=static fn()=> $trial;
ck(cms_trial_issue_inside($db,$trial['grant_id'],$approve,$now)===$trial['grant_id'],'durable group trial');
$spend=static fn(int $actor,int $request,array $r)=>cms_service_use_inside($db,$actor,$o,$s,$r,$id($request),$allowBoth,$now);
ck(cms_service_access_allowed($db,2,$o,$s,$resource,$allowBoth,$now),'group trial available');
ck($spend(2,201,$resource)['source']==='trial'&&$spend(2,201,$resource)['replayed'],'common usage replay');
denied(fn()=>$spend(2,201,$other));
denied(fn()=>$spend(5,201,$resource));
ck(!$spend(2,202,$other)['replayed'],'same policy across resources');
ck(!cms_service_access_allowed($db,2,$o,$s,$resource,$allowBoth,$now),'individual allowance exhausted');
ck($spend(5,203,$resource)['source']==='trial','independent member allowance');
$db->exec("DELETE FROM core_group_memberships WHERE kind='site' AND account_id=5");
ck(!cms_service_access_allowed($db,5,$o,$s,$other,$allowBoth,$now),'live group removal');
$db->exec("INSERT INTO core_group_memberships VALUES('site','trial-users',5,'active')");
ck(!$spend(5,204,$other)['replayed'],'rejoin retains allowance');
denied(fn()=>$spend(5,205,$other));
ck(cms_trial_issue_inside($db,$trial['grant_id'],$approve,$now)===$trial['grant_id'],'approval replay');
ck(!cms_service_access_allowed($db,2,$o,$s,$other,$allowBoth,$now),'approval does not recharge');
cms_trial_revoke_inside($db,$trial['grant_id'],str_repeat('d',64),4,static fn()=>true,$now);
ck(!cms_service_access_allowed($db,5,$o,$s,$resource,$allowBoth,$now),'terminal policy revoked');
ck((int)$db->query("SELECT count(*) FROM core_paid_entitlements WHERE grant_source='trial' AND receipt_sha256 IS NULL")->fetchColumn()===2,'no payment evidence fabricated');
$db->commit();
echo "SERVICE_TRIAL_STORAGE=PASS\n";
