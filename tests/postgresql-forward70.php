<?php
// SPDX-License-Identifier: MIT
// Real archived schema 69, independent clean schema 70 reference, separate
// candidate database, signed undo, interrupted rehearsal and actual commit.
if(PHP_SAPI!=='cli'||count($argv)!==1) exit(2);
require_once dirname(__DIR__).'/system/database/postgresql/forward70.php';
require_once dirname(__DIR__).'/system/database/baseline-receipts.php';
require_once dirname(__DIR__).'/system/database/postgresql/runtime-migration.php';
$socket=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');
$owner=getenv('CMS_TEST_PG_USER');$runtime=getenv('CMS_TEST_PG_RUNTIME');
$dir=getenv('CMS_TEST_PG_FORWARD_DIR');$cluster=getenv('CMS_TEST_PG_CLUSTER_ID');
if(!is_string($socket)||!preg_match('~^/tmp/cms-pg-[a-z0-9_]+/socket$~D',$socket)||
    !is_string($port)||!ctype_digit($port)||$owner!=='cms_fixture_owner'||$runtime!=='cms_fixture_runtime'||
    !is_string($cluster)||!preg_match('/^[1-9][0-9]{0,19}$/D',$cluster)||
    $dir!==dirname($socket).'/forward70/package-job-'.str_repeat('b',32)||realpath($dir)!==$dir||(fileperms($dir)&0777)!==0700)
    throw new DomainException('Private forward migration matrix required.');
$connect=static fn(string $database)=>cms_database_adapter('postgresql')->connect([
    'host'=>$socket,'port'=>(int)$port,'database'=>$database,'user'=>$owner]);
$source=$connect('cms_adapter_fixture');$candidate=$connect('cms_adapter_fixture_candidate');
$roles=new CmsPostgresqlRoles($owner,$runtime);$ids=['avatars','feeds','payments','sitemap'];
$old=CmsPostgresqlSchemaPlan::historical69Fixture($ids);$target=CmsPostgresqlSchemaPlan::create($ids);
$n=0;$ck=static function(bool $ok,string $label) use(&$n): void {
    if(!$ok) throw new LogicException($label);++$n;
};
foreach(['a551c3fd8e4d4c96b1cd2384b15930bb90b34a4f','ccb50e4a371c17a1d4add246b430e625699bd48a'] as $pin)
    $ck(cms_pg_history69_manifest_compatible('modules/payments/module.json',$pin),'Reviewed historical Payments manifest');
$ck(!cms_pg_history69_manifest_compatible('modules/payments/module.json',str_repeat('0',40))&&
    !cms_pg_history69_manifest_compatible('modules/avatars/module.json','ccb50e4a371c17a1d4add246b430e625699bd48a'),
    'Unreviewed revision or different owner rejected');
$sourceRef=$old->reference($source,$roles);$candidateRef=$old->reference($candidate,$roles);
$targetRef=$target->reference($candidate,$roles);
$ck($sourceRef===$candidateRef&&$sourceRef!==$targetRef,'independent native references');
$site=str_repeat('a',32);$op=str_repeat('b',32);$offer=str_repeat('c',64);
$context=CmsPostgresqlSignedReceipt::context($site,'cms_adapter_fixture',$roles);
$targetContext=CmsPostgresqlSignedReceipt::context($site,'cms_adapter_fixture_candidate',$roles);
// The independent matrix controller creates the fixture-only signing key
// seed and supplies it on stdin. The native evidence never selects its key.
$seed=stream_get_contents(STDIN,SODIUM_CRYPTO_SIGN_SEEDBYTES+1);
if(strlen($seed)!==SODIUM_CRYPTO_SIGN_SEEDBYTES)throw new DomainException('Private qualification signer required.');
$keys=sodium_crypto_sign_seed_keypair($seed);sodium_memzero($seed);
$secret=sodium_crypto_sign_secretkey($keys);$public=sodium_crypto_sign_publickey($keys);
sodium_memzero($keys);$sign=static fn(string $wire)=>sodium_crypto_sign_detached($wire,$secret);
$seal=static fn(array $ctx,array $ref,CmsPostgresqlSchemaPlan $plan)=>CmsPostgresqlSignedReceipt::verify(
    CmsSignedEvidence::seal($ctx+['reference'=>$ref],CmsPostgresqlSignedReceipt::DOMAIN,$public,$sign,CmsPostgresqlSignedReceipt::MAX_BYTES),
    $public,$ctx,$plan);
$sourceBaseline=$seal($context,$sourceRef,$old);$candidateBaseline=$seal($targetContext,$candidateRef,$old);
$targetBaseline=$seal($targetContext,$targetRef,$target);
$budget=16*1024*1024;$rowBudget=1024*1024;$checkpoint='20261210-000000-'.str_repeat('b',16);$at=2000000000;
try {
    cms_transaction($source,static fn(PDO $db)=>$old->applyFixtureInside($db,$roles));
    $source->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT 0');
    cms_transaction($source,static function(PDO $db) use($old,$sourceRef): void {
        $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
        $snapshot=$old->verifyInside($db,$sourceRef);
        $want=CmsDatabaseBaselineReceipts::derive($db,$old,'postgresql',$snapshot);
        foreach($want['modules'] as $row)
            cms_query($db,'INSERT INTO core_module_schema(module_id,table_prefix,storage,version,updated_at) VALUES(?,?,?,?,1)',array_values($row));
        foreach($want['migrations'] as $row)
            cms_query($db,'INSERT INTO core_module_migrations(module_id,version,sha256,applied_at) VALUES(?,?,?,1)',array_values($row));
        foreach($want['objects'] as $row)
            cms_query($db,'INSERT INTO core_module_objects(name,module_id,object_type,sha256) VALUES(?,?,?,?)',array_values($row));
        $account=static fn(string $name)=>cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,1,1)',
            [$name,$name.'@example.test','fixture']);
        $a=$account('migration-fixture');$deleted=$account('deleted-fixture');
        $origin='https://fixture.example.test';
        cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',
            [str_repeat('e',64),$a,$origin,4102444801]);
        cms_query($db,"INSERT INTO mod_avatars__records(space,record_key,format,payload,revision,updated_at)
            VALUES('module:avatars','migration.json','json',?,1,1)",['{"migration":"verified"}']);
        cms_query($db,'INSERT INTO mod_payments__services(service_id,origin,revision,title,currency,amount_minor,access_mode,duration_seconds,units,state,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
            [str_repeat('1',32),$origin,1,'Migration fixture','EUR',100,'metered',0,2,'draft',1]);
        $insert=static function(int $i,int $id) use($db,$origin): string {
            $key=sprintf('%032x',$i);
            cms_query($db,"INSERT INTO core_paid_entitlements(entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,
                quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,units_total,units_left)
                VALUES(?,?,?,?,?,1,?,'calculation','fixture','metered',1,1,2,2)",
                [$key,sprintf('%064x',$i),$id,$origin,str_repeat('1',32),str_repeat('2',64)]);
            return $key;
        };
        $one=$insert(10,$a);$two=$insert(11,$a);$three=$insert(12,$deleted);
        foreach([[$one,20],[$two,21],[$two,22],[$three,23]] as [$key,$r])
            cms_query($db,'INSERT INTO core_paid_uses(request_key,entitlement_id,used_at) VALUES(?,?,2)',[sprintf('%032x',$r),$key]);
        cms_query($db,"UPDATE core_paid_entitlements SET revoked_at=3,revoke_reason='refund',revoke_receipt_sha256=? WHERE entitlement_id=?",
            [str_repeat('3',64),$one]);
        cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$deleted]);
        cms_query($db,'INSERT INTO core_database_updates(checkpoint_id,plan_id,source_schema,target_schema,completed_at) VALUES(?,?,68,69,1)',
            ['20261209-000000-'.str_repeat('a',16),str_repeat('4',64)]);
        cms_database_reserve_writer($db);
    });
    $archive=$dir.'/before.zip';$statePath=$dir.'/before.json';
    $receipt=CmsPostgresqlUpdateArchive::create($source,$old,$sourceBaseline,$roles,$context,$op,$offer,$public,$sign,
        $archive,$statePath,$budget,$rowBudget,2);
    $candidate->exec('ALTER DATABASE cms_adapter_fixture_candidate CONNECTION LIMIT 0');
    $restored=CmsPostgresqlUpdateArchive::restoreCandidate($candidate,$old,$sourceBaseline,$context,$candidateBaseline,$targetContext,
        $roles,$op,$offer,$public,$archive,$statePath,$receipt,$budget,$rowBudget,3);
    $ck($restored['status']==='RESTORED_FIXTURE_NOT_ADMITTED','verified historical recovery');
    $state=CmsPostgresqlUpdateState::load($statePath,$public,$old,$sourceBaseline,$roles,$context,$op,$offer);
    $migrate=static fn(PDO $db,string $wire)=>CmsPostgresqlForward70::migrateInside($db,$old,$target,$sourceBaseline,$context,
        $candidateBaseline,$targetContext,$targetBaseline,$roles,$op,$offer,$public,$wire,$checkpoint,$at,$budget,$rowBudget,3);
    $unchanged=static fn(PDO $db)=>CmsPostgresqlUpdateState::captureInside($db,$old,$candidateBaseline,$roles,$targetContext,$budget,$rowBudget,2);
    $reject=static function(callable $fn) use($candidate,$ck): void {
        try {$fn();}
        catch(DomainException|InvalidArgumentException|RuntimeException|JsonException $e) {
            $ck(!$candidate->inTransaction(),'migration rejection rolled back');return;
        }
        throw new LogicException('Invalid forward migration accepted.');
    };
    $reject(fn()=>cms_transaction($candidate,fn(PDO $db)=>$migrate($db,$state->bytes.'x')));
    $reject(fn()=>cms_transaction($source,fn(PDO $db)=>$migrate($db,$state->bytes)));
    cms_rollback_snapshot($candidate,static function(PDO $db) use($migrate,$state,$ck): void {
        $db->exec("UPDATE cms_site.core_accounts SET password_hash='changed'");
        try {$migrate($db,$state->bytes);}
        catch(DomainException $e) {$ck(true,'changed recovered state rejected');return;}
        throw new LogicException('Changed recovery state admitted.');
    });
    $ck(cms_rollback_snapshot($candidate,$unchanged)===$state->payload['state'],'candidate unchanged after refusal');
    // Simulated interruption after all DDL and receipt writes but before
    // the outer transaction commits. The old schema/rows must reappear.
    try {
        cms_transaction($candidate,static function(PDO $db) use($migrate,$state): void {
            $migrate($db,$state->bytes);
            throw new LogicException('fixture-interrupted-before-commit');
        });
        throw new LogicException('Interruption was not raised.');
    } catch(LogicException $e) {
        if($e->getMessage()!=='fixture-interrupted-before-commit') throw $e;
        $ck(!$candidate->inTransaction(),'interrupted migration rolled back');
    }
    $ck(cms_rollback_snapshot($candidate,$unchanged)===$state->payload['state'],'all historical data and sequences restored');
    $result=cms_transaction($candidate,fn(PDO $db)=>$migrate($db,$state->bytes));
    $ck($result['status']==='MIGRATED_FIXTURE_NOT_ADMITTED','forward migration committed in candidate');
    $candidate->exec('SET search_path TO cms_site,pg_catalog,pg_temp');
    $rows=$candidate->query('SELECT grant_source,units_left,revoked_at,account_id IS NULL AS detached FROM core_paid_entitlements ORDER BY entitlement_id')->fetchAll(PDO::FETCH_ASSOC);
    $ck($rows===[
        ['grant_source'=>'payment','units_left'=>1,'revoked_at'=>3,'detached'=>false],
        ['grant_source'=>'payment','units_left'=>0,'revoked_at'=>null,'detached'=>false],
        ['grant_source'=>'payment','units_left'=>1,'revoked_at'=>null,'detached'=>true]],'revoked, exhausted and detached purchases preserved');
    $ck((int)$candidate->query('SELECT count(*) FROM core_paid_uses')->fetchColumn()===4&&
        (int)$candidate->query('SELECT count(*) FROM core_service_trials')->fetchColumn()===0,'historical receipts and no minted trials');
    $reject(fn()=>cms_transaction($candidate,fn(PDO $db)=>$migrate($db,$state->bytes)));
    cms_rollback_snapshot($source,static fn(PDO $db)=>$state->assertInside($db,$old,$sourceBaseline,$roles,$context,$op,$offer,$budget,$rowBudget,2));
    $ck(true,'original generation and undo state preserved');
    // Seal the actual committed candidate, not an earlier in-transaction
    // rehearsal. Bind the independent native proof to both exact OIDs.
    $targetState=cms_rollback_snapshot($candidate,static fn(PDO $db)=>CmsPostgresqlUpdateState::sealInside(
        $db,$target,$targetBaseline,$roles,$targetContext,$op,$offer,$public,$sign,$budget,$rowBudget,3));
    $ck($result['state_sha256']===cms_pg_schema_digest($targetState->payload['state']),'committed forward state differs');
    $targetState->persist($dir.'/candidate.json');
    $oid=static fn(PDO $db)=>(int)$db->query('SELECT oid::bigint FROM pg_catalog.pg_database WHERE datname=current_database()')->fetchColumn();
    $binding=['format'=>'skybridge.cms.native-generation-binding/2','operation_id'=>$op,'offer_sha256'=>$offer,
        'source_oid'=>$oid($source),'candidate_oid'=>$oid($candidate),
        'before_state_sha256'=>hash('sha256',$state->bytes),'candidate_state_sha256'=>hash('sha256',$targetState->bytes),
        'cluster_id'=>$cluster,'archive_sha256'=>$receipt['sha256'],'archive_bytes'=>$receipt['bytes'],
        'migration'=>$result];
    $domain="SkyBridge PostgreSQL native forward generation binding v2\n";
    $wire=CmsSignedEvidence::seal($binding,$domain,$public,$sign,CmsPostgresqlUpdateState::MAX_BYTES);
    $ck(CmsSignedEvidence::verify($wire,$public,$domain,CmsPostgresqlUpdateState::MAX_BYTES)===$binding,
        'forward native binding readback');
    cms_file_publish_private_json($dir.'/generation.json',$wire);
    // Sign the independently derived target reference for its eventual
    // canonical database name, not the temporary candidate name.
    $activeBaseline=$seal($context,$targetRef,$target);
    $activeBaseline->persist($dir.'/runtime-baseline.json');
    $generation=['cluster_id'=>$cluster,'candidate_oid'=>$oid($candidate),'operation_id'=>$op,
        'offer_sha256'=>$offer,'generation_sha256'=>hash('sha256',$wire)];
    $runtimeContext=CmsPostgresqlMigratedReceipt::context($context,$target,$activeBaseline,$generation);
    $runtimeWire=CmsSignedEvidence::seal($runtimeContext+['migration'=>$result,'completed_at'=>$at],
        CmsPostgresqlMigratedReceipt::DOMAIN,$public,$sign,CmsPostgresqlMigratedReceipt::MAX_BYTES);
    CmsPostgresqlMigratedReceipt::verify($runtimeWire,$public,$context,$target,$activeBaseline,$generation);
    cms_file_publish_private_json($dir.'/runtime-migration.json',$runtimeWire);
    cms_file_publish_private_json($dir.'/native-receipt.json',CmsSignedEvidence::json($receipt));
    echo 'POSTGRESQL_FORWARD_69_70=PASS checks='.$n.PHP_EOL;
} finally {
    unset($sign);sodium_memzero($secret);
    foreach([$source,$candidate] as $db) if($db->inTransaction()) $db->rollBack();
}
