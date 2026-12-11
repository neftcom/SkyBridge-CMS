<?php
// SPDX-License-Identifier: MIT
// Native trigger checks in a fresh private matrix database; not a site installer.
if(PHP_SAPI!=='cli'||count($argv)!==1) exit(2);
require_once dirname(__DIR__).'/system/database/postgresql/plan.php';
require_once dirname(__DIR__).'/system/core/service-trial-store.php';
$socket=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');
$user=getenv('CMS_TEST_PG_USER');
if(!is_string($socket)||!preg_match('~^/tmp/cms-pg-[a-z0-9_]+/socket$~D',$socket)||
    !is_string($port)||!ctype_digit($port)||$user!=='cms_fixture_owner')
    throw new DomainException('Private matrix database required.');
$db=cms_database_adapter('postgresql')->connect([
    'host'=>$socket,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$user]);
$plan=CmsPostgresqlSchemaPlan::create([]);
cms_transaction($db,static fn(PDO $db)=>$plan->applyFixtureInside($db));
$db->exec('SET search_path TO cms_site,pg_catalog,pg_temp');
$n=0;
$ck=static function(bool $ok,string $label) use(&$n): void {
    if(!$ok) throw new LogicException($label);
    ++$n;
};
$write=static fn(string $sql,array $args=[])=>cms_transaction($db,
    static fn(PDO $d)=>cms_query($d,$sql,$args)->closeCursor());
$denied=static function(callable $fn,string $state='23514') use($db,$ck): void {
    try {$fn();}
    catch(PDOException $e) {
        $ck((string)$e->getCode()===$state&&!$db->inTransaction(),'expected constraint rejection and rollback');
        return;
    }
    throw new LogicException('Invalid native entitlement operation accepted.');
};
$id=static fn(int $i): string=>sprintf('%032x',$i);
$hash=static fn(int $i): string=>sprintf('%064x',$i);
$account=cms_transaction($db,static fn(PDO $d)=>cms_insert_id($d,
    'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,1,?)',
    ['paid-fixture','paid-fixture@example.test','fixture',1]));
$origin='https://fixture.example.test';$service=$id(10);$kind='module.consultation';$resource='one';
$payment=$id(20);$trial=$id(21);$grant=$id(22);
$write('INSERT INTO core_paid_entitlements(entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,
    quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,units_total,units_left)
    VALUES(?,?,?,?,?,1,?,?,?,\'metered\',1,1,2,2)',
    [$payment,$hash(20),$account,$origin,$service,$hash(30),$kind,$resource]);
$balance=static fn(string $key): int=>(int)cms_query($db,
    'SELECT units_left FROM core_paid_entitlements WHERE entitlement_id=?',[$key])->fetchColumn();
$use=static fn(string $key,string $ent,string $target)=>$write(
    'INSERT INTO core_paid_uses(request_key,entitlement_id,used_at,service_id,resource_kind,resource_id)
    VALUES(?,?,2,?,?,?)',[$key,$ent,$service,$kind,$target]);
$denied(fn()=>$use($id(40),$payment,'other'));
$ck($balance($payment)===2,'wrong resource cannot debit purchase');
$use($id(40),$payment,$resource);
$ck($balance($payment)===1,'native purchase debit');
$denied(fn()=>$use($id(40),$payment,$resource),'23505');
$ck($balance($payment)===1,'duplicate request cannot debit purchase');
$use($id(41),$payment,$resource);
$ck($balance($payment)===0,'purchase exhausted');
$denied(fn()=>$use($id(42),$payment,$resource));
$ck($balance($payment)===0,'exhausted balance preserved');

$scope=json_encode([['service_id'=>$service,'resource'=>['kind'=>$kind,'id'=>$resource]]],JSON_THROW_ON_ERROR);
$write('INSERT INTO core_service_trials(grant_id,terms_sha256,revision,issuer_account_id,origin,principal,
    principal_account_id,site_group_id,live_account_id,scope_json,starts_at,units_total,issued_at)
    VALUES(?,?,1,?,?,\'account\',?,\'\',?,?,1,2,1)',
    [$grant,$hash(22),$account,$origin,$account,$account,$scope]);
$materialize=static fn(int $units)=>$write(
    'INSERT INTO core_paid_entitlements(entitlement_id,account_id,origin,access_mode,starts_at,issued_at,
    units_total,units_left,grant_source,trial_grant_id,trial_subject_id)
    VALUES(?,?,?,\'metered\',1,1,?,?,\'trial\',?,?)',
    [$trial,$account,$origin,$units,$units,$grant,$account]);
$denied(fn()=>$materialize(3));
$materialize(2);
$denied(fn()=>$use($id(43),$trial,'other'));
$ck($balance($trial)===2,'trial scope cannot be bypassed');
$use($id(43),$trial,$resource);
$ck($balance($trial)===1,'native trial debit');
$lookup=static function()use($db,$account,$origin,$service,$kind,$resource):array {
    return cms_rollback_snapshot($db,static function(PDO $db)use($account,$origin,$service,$kind,$resource):array {
        [$sql,$args]=cms_trial_candidate_query([$account,$origin,$service,$kind,$resource],2);
        return cms_query($db,$sql,$args)->fetchAll(PDO::FETCH_ASSOC);
    });
};
$rows=$lookup();
$ck(count($rows)===1&&$rows[0]['grant_id']===$grant&&$rows[0]['allowance_id']===$trial&&
    (int)$rows[0]['allowance_units_left']===1,'common optimized policy query on PostgreSQL');
$write('UPDATE core_service_trials SET revoked_at=2,revoke_receipt_sha256=? WHERE grant_id=?',[$hash(90),$grant]);
$denied(fn()=>$use($id(44),$trial,$resource));
$ck($lookup()===[],'revoked policy omitted by common query');
$ck($balance($trial)===1&&$balance($payment)===0,'revoked trial cannot debit and purchase unchanged');
$ck((int)$db->query('SELECT count(*) FROM core_paid_uses')->fetchColumn()===3,'only committed usage receipts retained');
$ck(!$db->inTransaction(),'native fixture transactions closed');
echo 'POSTGRESQL_PAID_ENTITLEMENTS=PASS checks='.$n.PHP_EOL;
