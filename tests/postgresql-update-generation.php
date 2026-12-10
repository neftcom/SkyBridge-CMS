<?php
// SPDX-License-Identifier: MIT
// Prepare a complete independently verified second generation, retaining
// the original in its own closed local DB. The matrix alone switches names.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/database/postgresql/update-archive.php';
require_once dirname(__DIR__).'/system/database/postgresql/runtime-candidate.php';

$socket=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');
$owner=getenv('CMS_TEST_PG_USER');$runtime=getenv('CMS_TEST_PG_RUNTIME');
$dir=getenv('CMS_TEST_PG_GENERATION_DIR');
$mode=$argv[1]??'primitive';
if(count($argv)>2||!in_array($mode,['primitive','host-commit','host-rollback'],true)||
    !is_string($socket)||!preg_match('~^/tmp/cms-pg-[a-z0-9_]+/socket$~D',$socket)||
    !is_string($port)||!ctype_digit($port)||$owner!=='cms_fixture_owner'||$runtime!=='cms_fixture_runtime'||
    $dir!==dirname($socket).($mode==='primitive'?'':'/'.$mode.'/state').'/package-job-'.str_repeat('b',32)||
    realpath($dir)!==$dir||!is_dir($dir)||(fileperms($dir)&0777)!==0700)
    throw new DomainException('Private matrix generation fixture required.');
$connect=static fn(string $database)=>cms_database_adapter('postgresql')->connect([
    'host'=>$socket,'port'=>(int)$port,'database'=>$database,'user'=>$owner]);
$source=$connect('cms_adapter_fixture');$candidate=$connect('cms_adapter_fixture_candidate');
$roles=new CmsPostgresqlRoles($owner,$runtime);
$plan=CmsPostgresqlSchemaPlan::create(['avatars','sitemap']);
$sourceRef=$plan->reference($source,$roles);$candidateRef=$plan->reference($candidate,$roles);
if($sourceRef!==$candidateRef) throw new LogicException('Independent candidate schema reference differs.');
$site=str_repeat('a',32);$operation=str_repeat('b',32);$offer=str_repeat('c',64);
$context=CmsPostgresqlSignedReceipt::context($site,'cms_adapter_fixture',$roles);
$targetContext=CmsPostgresqlSignedReceipt::context($site,'cms_adapter_fixture_candidate',$roles);
$seed=stream_get_contents(STDIN,SODIUM_CRYPTO_SIGN_SEEDBYTES+1);
if(strlen($seed)!==SODIUM_CRYPTO_SIGN_SEEDBYTES)throw new DomainException('Private qualification signer required.');
$keys=sodium_crypto_sign_seed_keypair($seed);sodium_memzero($seed);
$secret=sodium_crypto_sign_secretkey($keys);$public=sodium_crypto_sign_publickey($keys);
sodium_memzero($keys);$sign=static fn(string $wire)=>sodium_crypto_sign_detached($wire,$secret);
$seal=static function(array $ctx,array $ref) use($plan,$public,$sign): CmsPostgresqlSignedReceipt {
    return CmsPostgresqlSignedReceipt::verify(
        CmsSignedEvidence::seal($ctx+['reference'=>$ref],CmsPostgresqlSignedReceipt::DOMAIN,$public,$sign,CmsPostgresqlSignedReceipt::MAX_BYTES),
        $public,$ctx,$plan);
};
$baseline=$seal($context,$sourceRef);$targetBaseline=$seal($targetContext,$candidateRef);
$budget=16*1024*1024;$rowBudget=1024*1024;
try {
    cms_transaction($source,static fn(PDO $db)=>$plan->applyFixtureInside($db,$roles));
    $source->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT 0');
    cms_transaction($source,static fn(PDO $db)=>CmsPostgresqlRuntimeCandidate::prepareFixtureInside($db,$plan,$baseline,$roles,$context,1));
    cms_transaction($source,static function(PDO $db): void {
        $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
        $id=cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,1,?)',
            ['generation-fixture','generation@example.test','fixture',4102444800]);
        cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',
            [str_repeat('e',64),$id,'https://fixture.example.test',4102444801]);
        cms_query($db,"INSERT INTO mod_avatars__records(space,record_key,format,payload,revision,updated_at)
            VALUES('module:avatars','generation.json','json',?,1,1)",['{"generation":"verified"}']);
        cms_database_reserve_writer($db);
    });
    $archive=$dir.'/before.zip';$statePath=$dir.'/before.json';
    $receipt=CmsPostgresqlUpdateArchive::create($source,$plan,$baseline,$roles,$context,$operation,$offer,$public,$sign,
        $archive,$statePath,$budget,$rowBudget,2);
    $candidate->exec('ALTER DATABASE cms_adapter_fixture_candidate CONNECTION LIMIT 0');
    $restored=CmsPostgresqlUpdateArchive::restoreCandidate($candidate,$plan,$baseline,$context,$targetBaseline,$targetContext,
        $roles,$operation,$offer,$public,$archive,$statePath,$receipt,$budget,$rowBudget,3);
    if($restored['status']!=='RESTORED_FIXTURE_NOT_ADMITTED') throw new LogicException('Candidate restore not verified.');
    $sourceState=CmsPostgresqlUpdateState::load($statePath,$public,$plan,$baseline,$roles,$context,$operation,$offer);
    $targetState=cms_rollback_snapshot($candidate,static fn(PDO $db)=>CmsPostgresqlUpdateState::sealInside(
        $db,$plan,$targetBaseline,$roles,$targetContext,$operation,$offer,$public,$sign,$budget,$rowBudget,3));
    if($sourceState->payload['state']!==$targetState->payload['state'])
        throw new LogicException('Candidate differs from the original generation.');
    cms_rollback_snapshot($source,static fn(PDO $db)=>$sourceState->assertInside(
        $db,$plan,$baseline,$roles,$context,$operation,$offer,$budget,$rowBudget,1));
    $targetState->persist($dir.'/candidate.json');
    CmsPostgresqlUpdateState::load($dir.'/candidate.json',$public,$plan,$targetBaseline,$roles,$targetContext,$operation,$offer);
    $oid=static fn(PDO $db)=>(int)$db->query('SELECT oid::bigint FROM pg_catalog.pg_database WHERE datname=current_database()')->fetchColumn();
    $binding=['format'=>'skybridge.cms.native-generation-binding/1','operation_id'=>$operation,'offer_sha256'=>$offer,
        'source_oid'=>$oid($source),'candidate_oid'=>$oid($candidate),
        'before_state_sha256'=>hash('sha256',$sourceState->bytes),'candidate_state_sha256'=>hash('sha256',$targetState->bytes)];
    $bindingDomain="SkyBridge PostgreSQL native generation binding v1\n";
    $bindingWire=CmsSignedEvidence::seal($binding,$bindingDomain,$public,$sign,CmsPostgresqlUpdateState::MAX_BYTES);
    if(CmsSignedEvidence::verify($bindingWire,$public,$bindingDomain,CmsPostgresqlUpdateState::MAX_BYTES)!==$binding)
        throw new LogicException('Native generation binding signature differs.');
    cms_file_publish_private_json($dir.'/generation.json',$bindingWire);
    cms_file_publish_private_json($dir.'/native-receipt.json',CmsSignedEvidence::json($receipt));
    echo 'POSTGRESQL_GENERATION_PREPARED=PASS'.PHP_EOL;
} finally {
    unset($sign);sodium_memzero($secret);
    if($source->inTransaction()) $source->rollBack();
    if($candidate->inTransaction()) $candidate->rollBack();
    $source=null;$candidate=null;
}
