<?php
// Run after reviewed schema 70 integration in the actual CMS checkout.
// This native PDO test is not a stand-alone production script.
if(PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/system/core/trial-entitlements.php';
$n=0;
function trial_ck(bool $ok,string $label): void {global $n;if(!$ok)throw new LogicException($label);++$n;}
function trial_denied(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException|PDOException $e){trial_ck(true,'rejected');return;}throw new RuntimeException('Invalid trial accepted.');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STRINGIFY_FETCHES=>false]);
$db->exec('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;CREATE TABLE core_accounts(id INTEGER PRIMARY KEY AUTOINCREMENT,email_checked INTEGER NOT NULL,banned_until INTEGER NOT NULL);CREATE TABLE core_site_owner(account_id INTEGER PRIMARY KEY);CREATE TABLE core_records(revision INTEGER NOT NULL);INSERT INTO core_accounts VALUES (1,1,0),(2,1,0),(3,0,0),(4,1,0);INSERT INTO core_site_owner VALUES(4)');
$db->exec(file_get_contents(dirname(__DIR__).'/system/core/paid-entitlements.sql'));
$now=time();$origin='https://example.test';$service=str_repeat('a',32);$resource=['kind'=>'module.interpretation','id'=>'general'];
$id=static fn(int $i):string=>sprintf('%032x',$i);
$v=['issuer_id'=>4,'account_id'=>1,'origin'=>$origin,'service_id'=>$service,'resource'=>$resource,'approved_at'=>$now,'expires_at'=>$now+10,'units'=>2,'receipt_sha256'=>str_repeat('b',64)];
$acl=static fn(PDO $db,int $actor,string $o,string $s,array $r):bool=>$o===$origin&&$s===$service&&$r===$resource;
$db->beginTransaction();
$issue=static fn(int $i,array $x,int $at=0)=>cms_trial_issue_inside($db,$id($i),static fn()=>$x,$acl,$at?:$now);
$allowed=static fn(int $actor=1,int $at=0)=>cms_paid_access_allowed($db,$actor,$origin,$service,$resource,$acl,$at?:$now);
$use=static fn(int $i,int $at=0)=>cms_paid_use_inside($db,1,$origin,$service,$resource,$id($i),$acl,$at?:$now);
trial_ck(!$allowed(),'no trial by default');
trial_denied(fn()=>cms_trial_issue_inside($db,$id(1),static fn()=>null,$acl,$now));
trial_denied(fn()=>$issue(1,array_replace($v,['issuer_id'=>2])));
trial_denied(fn()=>$issue(1,array_replace($v,['account_id'=>3])));
trial_denied(fn()=>$issue(1,array_replace($v,['units'=>0,'expires_at'=>null])));
trial_denied(fn()=>$issue(1,array_replace($v,['approved_at'=>$now+1])));
trial_ck($issue(1,$v)===$id(1),'approved personal trial');
trial_ck($issue(1,$v)===$id(1),'approval replay');
trial_denied(fn()=>$issue(2,$v));
trial_denied(fn()=>$issue(1,array_replace($v,['units'=>3])));
trial_ck($allowed()&&!$allowed(2),'exact recipient');
trial_ck(!cms_paid_access_allowed($db,1,$origin,$service,$resource,static fn()=>false,$now),'live resource ACL');
trial_ck($allowed(1,$now+9)&&!$allowed(1,$now+10),'exclusive expiry');
trial_ck(!$use(101)['replayed']&&$use(101)['replayed'],'idempotent execution receipt');
trial_ck(!$use(102)['replayed']&&!$allowed(),'trial exhausted');
trial_denied(fn()=>$use(103));
trial_ck($issue(1,$v)===$id(1)&&!$allowed(),'approval replay cannot recharge');
trial_denied(fn()=>cms_paid_revoke_inside($db,$id(1),'refund',str_repeat('c',64),static fn()=>true,$now));
$db->rollBack();
trial_ck((int)$db->query('SELECT count(*) FROM core_paid_entitlements')->fetchColumn()===0,'transaction rollback');
echo 'NATIVE_TRIAL=PASS checks='.$n.PHP_EOL;
