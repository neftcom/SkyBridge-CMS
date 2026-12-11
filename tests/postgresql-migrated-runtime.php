<?php
// SPDX-License-Identifier: MIT
// Re-open the switched canonical generation as the restricted runtime role.
// The matrix passes the independently pinned public key and native binding.
if(PHP_SAPI!=='cli'||count($argv)!==2||!in_array($argv[1],['target','restored'],true))exit(2);
require_once dirname(__DIR__).'/system/database/postgresql/runtime-candidate.php';
$socket=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');$runtime=getenv('CMS_TEST_PG_RUNTIME');
$dir=getenv('CMS_TEST_PG_FORWARD_DIR');
if(!is_string($socket)||!preg_match('~^/tmp/cms-pg-[a-z0-9_]+/socket$~D',$socket)||
    !is_string($port)||!ctype_digit($port)||$runtime!=='cms_fixture_runtime'||
    $dir!==dirname($socket).'/forward70/package-job-'.str_repeat('b',32)||realpath($dir)!==$dir)
    throw new DomainException('Private migrated generation matrix required.');
$input=json_decode(stream_get_contents(STDIN,16385),true,16,JSON_THROW_ON_ERROR);
if(!is_array($input)||array_keys($input)!==['public','generation']||
    !is_string($input['public'])||!preg_match('/^[a-f0-9]{64}$/D',$input['public']))
    throw new InvalidArgumentException('Pinned controller evidence required.');
$public=hex2bin($input['public']);$generation=$input['generation'];
$roles=new CmsPostgresqlRoles('cms_fixture_owner',$runtime);
$plan=CmsPostgresqlSchemaPlan::create(['avatars','feeds','payments','sitemap']);
$context=CmsPostgresqlSignedReceipt::context(str_repeat('a',32),'cms_adapter_fixture',$roles);
$baseline=CmsPostgresqlSignedReceipt::load($dir.'/runtime-baseline.json',$public,$context,$plan);
$wire=CmsSignedEvidence::read($dir.'/runtime-migration.json',CmsPostgresqlMigratedReceipt::MAX_BYTES);
$proof=CmsPostgresqlMigratedReceipt::verify($wire,$public,$context,$plan,$baseline,$generation);
$db=cms_database_adapter('postgresql')->connect(['host'=>$socket,'port'=>(int)$port,
    'database'=>'cms_adapter_fixture','user'=>$runtime]);
$n=0;$ck=static function(bool $ok,string $why)use(&$n):void{
    if(!$ok)throw new LogicException($why);++$n;
};
$reject=static function(callable $fn)use($db,$ck):void{
    try{$fn();}
    catch(DomainException|InvalidArgumentException|RuntimeException|JsonException $e){
        $ck(!$db->inTransaction(),'denied runtime scope ended');return;
    }
    throw new LogicException('Invalid runtime admission accepted.');
};
$called=false;
$callback=static function()use(&$called):void{$called=true;};
$run=static fn(callable $fn,?CmsPostgresqlMigratedReceipt $p)=>CmsPostgresqlRuntimeCandidate::run(
    $db,$plan,$baseline,$roles,$context,$fn,true,$p);
$reject(fn()=>$run($callback,null));
$ck(!$called,'clean-install receipt cannot admit migrated database');
if($argv[1]==='restored'){
    $reject(fn()=>$run($callback,$proof));$ck(!$called,'old generation cannot reuse migrated admission');
    echo 'POSTGRESQL_RESTORED_RUNTIME_REFUSAL=PASS checks='.$n.PHP_EOL;exit;
}
foreach(['candidate_oid'=>1,'cluster_id'=>'1','generation_sha256'=>str_repeat('0',64)] as $key=>$value)
    $reject(fn()=>CmsPostgresqlMigratedReceipt::verify($wire,$public,$context,$plan,$baseline,array_replace($generation,[$key=>$value])));
$reject(fn()=>CmsPostgresqlMigratedReceipt::verify($wire,random_bytes(32),$context,$plan,$baseline,$generation));
$bad=json_decode($wire,true,16,JSON_THROW_ON_ERROR);$bad['signature']=str_repeat('0',128);
$reject(fn()=>CmsPostgresqlMigratedReceipt::verify(CmsSignedEvidence::json($bad),$public,$context,$plan,$baseline,$generation));
$run(static function(PDO $db)use($ck,$plan):void{
    cms_core_verify_schema($db,70);
    foreach(cms_module_schema_status_many(array_keys($plan->modules),$db) as $row)
        $ck($row['status']==='ready','module receipts survived migration');
    $ck($db->query('SELECT login FROM core_accounts')->fetchColumn()==='migration-fixture','existing account visible');
    $ck((int)$db->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===1,'existing session visible');
    $ck((int)$db->query('SELECT count(*) FROM core_paid_uses')->fetchColumn()===4,'paid history visible');
    $ck($db->query('SHOW transaction_read_only')->fetchColumn()==='on','read-only migrated runtime');
},$proof);
$reject(fn()=>CmsPostgresqlRuntimeCandidate::current($db));
// Exercise the actual writable runtime boundary but abort before commit.
// The controller will later compare the original retained generation.
try {
    CmsPostgresqlRuntimeCandidate::run($db,$plan,$baseline,$roles,$context,
        static function(PDO $db)use($ck):void{
            cms_database_reserve_writer($db);
            $q=cms_query($db,"UPDATE mod_avatars__records SET payload=? WHERE record_key='migration.json'",
                ['{"migration":"temporary"}']);
            $ck($q->rowCount()===1,'ordinary restricted runtime write');
            throw new LogicException('fixture-rollback');
        },false,$proof);
    throw new LogicException('Expected callback rollback.');
} catch(LogicException $e) {
    if($e->getMessage()!=='fixture-rollback')throw $e;
}
$run(static function(PDO $db)use($ck):void{
    $ck($db->query("SELECT payload FROM mod_avatars__records WHERE record_key='migration.json'")->fetchColumn()===
        '{"migration":"verified"}','runtime callback rollback preserved existing record');
},$proof);
try {
    CmsPostgresqlRuntimeCandidate::run($db,$plan,$baseline,$roles,$context,
        static fn(PDO $db)=>$db->exec('UPDATE core_schema_migrations SET applied_at=applied_at+1'),false,$proof);
    throw new LogicException('Runtime changed protected migration history.');
} catch(PDOException $e) {
    $ck(($e->errorInfo[0]??null)==='42501','runtime cannot rewrite migration receipts');
}
$reject(fn()=>CmsPostgresqlRuntimeCandidate::current($db));
$ck(!$db->inTransaction(),'no admission retained after callback');
echo 'POSTGRESQL_MIGRATED_RUNTIME=PASS checks='.$n.PHP_EOL;
