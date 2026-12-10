<?php
// SPDX-License-Identifier: MIT
// Full native recovery test. The matrix creates a new local fixture DB
// before invoking this file. No production site or runtime is admitted.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/database/postgresql/update-archive.php';
require_once dirname(__DIR__).'/system/database/postgresql/runtime-candidate.php';

$n=0;
function ck_archive(bool $ok,string $label): void {
    global $n;if(!$ok) throw new LogicException('Native recovery: '.$label);++$n;
}
function reject_archive(callable $fn,string $label): void {
    try {$fn();} catch(DomainException|InvalidArgumentException|RuntimeException|LengthException|JsonException $e) {
        ck_archive(true,$label);return;
    }
    throw new LogicException('Unexpected acceptance: '.$label);
}
$socket=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');
$owner=getenv('CMS_TEST_PG_USER');$runtime=getenv('CMS_TEST_PG_RUNTIME');
if(count($argv)!==1||!is_string($socket)||!preg_match('~^/tmp/cms-pg-[a-z0-9_]+/socket$~D',$socket)||
    !is_string($port)||!ctype_digit($port)||$owner!=='cms_fixture_owner'||$runtime!=='cms_fixture_runtime')
    throw new DomainException('Private matrix cluster required.');
$db=cms_database_adapter('postgresql')->connect(['host'=>$socket,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$owner]);
$roles=new CmsPostgresqlRoles($owner,$runtime);
$plan=CmsPostgresqlSchemaPlan::create(['avatars','sitemap']);
$reference=$plan->reference($db,$roles);$context=CmsPostgresqlSignedReceipt::context(str_repeat('a',32),'cms_adapter_fixture',$roles);
$keys=sodium_crypto_sign_keypair();$secret=sodium_crypto_sign_secretkey($keys);$public=sodium_crypto_sign_publickey($keys);
sodium_memzero($keys);$sign=static fn(string $wire)=>sodium_crypto_sign_detached($wire,$secret);
$wire=CmsSignedEvidence::seal($context+['reference'=>$reference],CmsPostgresqlSignedReceipt::DOMAIN,$public,$sign,CmsPostgresqlSignedReceipt::MAX_BYTES);
$baseline=CmsPostgresqlSignedReceipt::verify($wire,$public,$context,$plan);
$dir=sys_get_temp_dir().'/cms-pg-undo-'.bin2hex(random_bytes(16));
if(!mkdir($dir,0700)) throw new RuntimeException('Private native recovery directory unavailable.');
$archive=$dir.'/before.zip';$statePath=$dir.'/before.json';
$operation=str_repeat('b',32);$offer=str_repeat('c',64);$budget=16*1024*1024;$rowBudget=1024*1024;
$closed=false;
$hasSchema=static fn()=> $db->query("SELECT 1 FROM pg_catalog.pg_namespace WHERE nspname='cms_site'")->fetchColumn()!==false;
$create=static fn()=>CmsPostgresqlUpdateArchive::create($db,$plan,$baseline,$roles,$context,$operation,$offer,$public,$sign,
    $archive,$statePath,$budget,$rowBudget,2);
$restore=static fn(string $path,string $state,array $receipt,string $op)=>CmsPostgresqlUpdateArchive::restore(
    $db,$plan,$baseline,$roles,$context,$op,$offer,$public,$path,$state,$receipt,$budget,$rowBudget,3);
try {
    cms_transaction($db,static fn(PDO $db)=>$plan->applyFixtureInside($db,$roles));
    reject_archive($create,'open admission cannot create archive');
    ck_archive(!file_exists($archive)&&!file_exists($statePath),'no evidence on rejected capture');
    $db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT 0');$closed=true;
    cms_transaction($db,static fn(PDO $db)=>CmsPostgresqlRuntimeCandidate::prepareFixtureInside($db,$plan,$baseline,$roles,$context,1));
    $binary="\x00\xff\x80\n\x00".str_repeat('data',300);
    $session=str_repeat('e',64);
    $id=cms_transaction($db,static function(PDO $db) use($binary,$session): int {
        $db->exec('SET LOCAL search_path TO cms_site,pg_catalog,pg_temp');
        $new=static fn(string $name)=>cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,1,?)',
            [$name,$name.'@example.test','private-fixture-hash',4102444800]);
        $id=$new('retained');$burned=$new('deleted');
        cms_query($db,'DELETE FROM core_accounts WHERE id=?',[$burned]);
        cms_query($db,'INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)',
            [$session,$id,'https://fixture.example.test',4102444801]);
        cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,revision,updated_at) VALUES('core','fixture.json','json',?,7,8)",
            ['{ "int": 9007199254740993, "text": "é" }']);
        cms_query($db,"INSERT INTO mod_avatars__records(space,record_key,format,payload,revision,updated_at) VALUES('module:avatars','fixture.json','json',?,2,3)",
            ['{"text":"α"}']);
        $hash=hash('sha256',$binary);
        cms_query($db,'INSERT INTO core_file_payloads VALUES(?,?)',[$hash,strlen($binary)]);
        cms_query($db,"INSERT INTO core_file_payload_chunks VALUES(?,0,decode(?,'hex'))",[$hash,bin2hex($binary)]);
        cms_database_reserve_writer($db);
        return $id;
    });
    $receipt=$create();
    ck_archive($receipt['format']===CmsPostgresqlUpdateArchive::FORMAT&&(fileperms($archive)&0777)===0600&&
        (fileperms($statePath)&0777)===0600,'private native archive and signed state published');
    $state=CmsPostgresqlUpdateState::load($statePath,$public,$plan,$baseline,$roles,$context,$operation,$offer);
    $original=$state->payload['state'];
    ck_archive($original['tables']['core_user_sessions']['rows']===1&&
        $original['sequences']['core_accounts_id_seq']['is_called']&&
        $original['sequences']['core_accounts_id_seq']['last_value']===$id+1,'session and deleted identity floor included');
    ck_archive($original['tables']['core_file_payload_chunks']['rows']===1&&$original['tables']['core_write_scopes']['rows']===1,
        'binary data and local write state included');
    reject_archive($create,'cannot overwrite existing checkpoint');
    reject_archive(fn()=>$restore($archive,$statePath,$receipt,$operation),'existing schema cannot be replaced');
    cms_rollback_snapshot($db,static fn(PDO $db)=>$state->assertInside($db,$plan,$baseline,$roles,$context,
        $operation,$offer,$budget,$rowBudget,2));
    reject_archive(fn()=>$restore($archive,$statePath,$receipt,str_repeat('d',32)),'wrong operation rejected');
    $broken=$dir.'/damaged.zip';
    if(!copy($archive,$broken)||!chmod($broken,0600)) throw new RuntimeException('Native ZIP fixture copy failed.');
    file_put_contents($broken,'changed',FILE_APPEND);
    reject_archive(fn()=>$restore($broken,$statePath,$receipt,$operation),'corrupt archive bytes rejected');

    // An authenticated but invalid row tests the actual late FK rollback.
    // Re-seal the synthetic evidence with the test-only key and regenerate
    // the outer digest, so rejection cannot occur just at a checksum gate.
    $badPath=$dir.'/bad.zip';$badStatePath=$dir.'/bad.json';
    if(!copy($archive,$badPath)||!chmod($badPath,0600)) throw new RuntimeException('Bad ZIP fixture copy failed.');
    $zip=new ZipArchive();
    if($zip->open($badPath)!==true) throw new RuntimeException('Bad ZIP fixture unavailable.');
    try {
        $member='tables/core_user_sessions.jsonl';
        $line=$zip->getFromName($member);
        if(!is_string($line)||!str_ends_with($line,"\n")||!str_contains($line,'"account_id":'.$id.','))
            throw new LogicException('Expected native session row unavailable.');
        $row=str_replace('"account_id":'.$id.',','"account_id":9223372036854775806,',substr($line,0,-1));
        $bad=$state->payload;
        $bad['state']['tables']['core_user_sessions']=['rows'=>1,'bytes'=>strlen($row),'sha256'=>hash('sha256',strlen($row).':'.$row)];
        $badWire=CmsSignedEvidence::seal($bad,CmsPostgresqlUpdateState::DOMAIN,$public,$sign,CmsPostgresqlUpdateState::MAX_BYTES);
        foreach([$member=>$row."\n",'state.json'=>$badWire] as $path=>$raw)
            if(!$zip->addFromString($path,$raw)||!$zip->setExternalAttributesName($path,ZipArchive::OPSYS_UNIX,0100600<<16))
                throw new RuntimeException('Bad ZIP fixture member failed.');
    } finally {if(!$zip->close()) throw new RuntimeException('Bad ZIP fixture completion failed.');}
    chmod($badPath,0600);
    $badState=CmsPostgresqlUpdateState::verify($badWire,$public,$plan,$baseline,$roles,$context,$operation,$offer);
    $badState->persist($badStatePath);
    $badReceipt=['format'=>CmsPostgresqlUpdateArchive::FORMAT,'state_sha256'=>hash('sha256',$badWire)]+cms_file_measure_regular($badPath);

    // Test driver alone discards its disposable schema. The recovery
    // implementation itself never has DROP/replace authority.
    $db->exec('DROP SCHEMA cms_site CASCADE');
    ck_archive(!$hasSchema(),'fixture target absent before recovery');
    try {
        $restore($badPath,$badStatePath,$badReceipt,$operation);
        throw new LogicException('Authentic invalid FK unexpectedly restored.');
    } catch(PDOException $error) {
        ck_archive(($error->errorInfo[0]??null)==='23503','real deferred FK failure');
    }
    ck_archive(!$hasSchema()&&!$db->inTransaction(),'failed recovery rolls back all new schema and rows');
    $result=$restore($archive,$statePath,$receipt,$operation);
    ck_archive($result===['status'=>'RESTORED_FIXTURE_NOT_ADMITTED','state_sha256'=>$receipt['state_sha256']],
        'full native reconstruction verified before commit');
    cms_rollback_snapshot($db,static fn(PDO $db)=>$state->assertInside($db,$plan,$baseline,$roles,$context,
        $operation,$offer,$budget,$rowBudget,1));
    ck_archive($db->query('SELECT token_hash FROM cms_site.core_user_sessions')->fetchColumn()===$session&&
        $db->query("SELECT encode(data,'hex') FROM cms_site.core_file_payload_chunks")->fetchColumn()===bin2hex($binary),
        'native local session and binary contents restored');
    $next=cms_transaction($db,static fn(PDO $db)=>cms_insert_id($db,
        'INSERT INTO cms_site.core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',
        ['after-restore','after-restore@example.test','fixture',4102444800]));
    ck_archive($next===$id+2,'deleted identity is never reused');
    ck_archive(!cms_database_backends()['postgresql']['installable'],'live site backend remains unadmitted');
    // Hand the exact already verified disposable checkpoint to the common
    // Python journal qualification. The matrix alone creates this folder.
    $handoff=getenv('CMS_TEST_PG_CHECKPOINT_DIR');
    if($handoff!==false) {
        if($handoff!==dirname($socket).'/checkpoint'||realpath($handoff)!==$handoff||
            !is_dir($handoff)||(fileperms($handoff)&0777)!==0700)
            throw new DomainException('Private checkpoint qualification handoff required.');
        $mask=umask(0077);
        try {
            foreach(['before.zip'=>$archive,'before.json'=>$statePath] as $name=>$source) {
                $target=$handoff.'/'.$name;
                if(file_exists($target)||is_link($target)||!copy($source,$target)||!chmod($target,0600)||
                    cms_file_measure_regular($target)!==cms_file_measure_regular($source))
                    throw new RuntimeException('Native checkpoint qualification handoff differs.');
            }
            cms_file_publish_private_json($handoff.'/native-receipt.json',CmsSignedEvidence::json($receipt));
        } finally {umask($mask);}
    }
    echo 'POSTGRESQL_FULL_UPDATE_ARCHIVE=PASS checks='.$n.' tables='.count($original['tables']).' sequences='.count($original['sequences']).PHP_EOL;
} finally {
    unset($sign);sodium_memzero($secret);
    if($db->inTransaction()) $db->rollBack();
    if($hasSchema()) $db->exec('DROP SCHEMA cms_site CASCADE');
    if($closed) $db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT -1');
    sps_backup_remove_tree($dir);
}
