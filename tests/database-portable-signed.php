<?php
// SPDX-License-Identifier: MIT
if(!defined('CMS_PORTABLE_TEST_RUN')) exit(2);
require_once dirname(__DIR__).'/system/database/portable-signed-checkpoint.php';

// Exercise a real disk-backed source prepared by the ordinary SQLite
// core/module lifecycle, then the existing physical snapshot service.
// No connection to an installed user's database.
$diskIds=['avatars','sitemap','text-library'];
if(isset($full->plan->modules['payments'])) {$diskIds[]='payments';sort($diskIds,SORT_STRING);}
$diskRoot=$fullDir.'/disk-source';
if(!mkdir($diskRoot,0700)) throw new RuntimeException('Disk source directory unavailable.');
try {
    $mask=umask(0077);
    try {$disk=cms_db_connect($diskRoot.'/source.sqlite3');} finally {umask($mask);}
    if(!chmod($diskRoot.'/source.sqlite3',0600)) throw new RuntimeException('Disk source permissions failed.');
    cms_transaction($disk,static function(PDO $db) use($diskIds): void {
        cms_core_install_inside($db);
        foreach($diskIds as $id)
            cms_module_prepare_one($db,cms_module_package($id),false);
        cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at)
            VALUES(11,'signed-fixture','signed@example.test','fixture',1,1)");
        cms_query($db,"INSERT INTO core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,11,'https://example.test',4102444800)",[str_repeat('f',64)]);
        cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,revision,updated_at)
            VALUES('core','signed-fixture.json','json',?,1,1)",['{"fixture":true}']);
        cms_query($db,"INSERT INTO mod_avatars__records(space,record_key,format,payload,revision,updated_at)
            VALUES('module:avatars','signed-fixture.json','json',?,1,1)",['{ "name": "α" }']);
        cms_query($db,"INSERT INTO core_accounts(id,login,email,password_hash,created_at) VALUES(42,'deleted','deleted@example.test','fixture',1)");
        $db->exec('DELETE FROM core_accounts WHERE id=42');
    });
    if(in_array('payments',$diskIds,true)) {
        $guards=array_filter(cms_module_owned_objects($disk,'payments'),static fn($object)=>$object['type']==='trigger');
        pt_check(count($guards)===3,'ordinary module lifecycle registers all payment guards');
        $installed=cms_module_installed($disk,'payments');$package=cms_module_package('payments');
        cms_module_check_receipts($disk,$package,$installed);
        $name=array_key_first($guards);
        pt_reject(fn()=>cms_transaction($disk,function(PDO $db) use($name,$package,$installed): void {
            $db->exec('DROP TRIGGER '.$name);
            cms_query($db,'DELETE FROM core_module_objects WHERE name=?',[$name]);
            cms_module_check_receipts($db,$package,$installed);
        }),'missing payment guard and receipt rejected independently');
        cms_module_check_receipts($disk,$package,$installed);
        pt_reject(fn()=>cms_transaction($disk,function(PDO $db) use($package,$installed): void {
            $db->exec("CREATE TRIGGER foreign_guard BEFORE UPDATE ON mod_payments__orders BEGIN SELECT RAISE(ABORT,'foreign'); END");
            cms_module_check_receipts($db,$package,$installed);
        }),'cross-boundary trigger rejected during ordinary receipt verification');
    }
    // Populate synthetic derived state on the real installed schema.
    $titleId='c-'.str_repeat('a',32);
    cms_transaction($disk,static function(PDO $db)use($titleId): void {
        cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('signed-title-fixture','Fixture')");
        cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at)
            VALUES(?,'signed-title-fixture','Fixture title','en','draft',0,1,1)",[$titleId]);
        cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[$titleId,'Fixture body']);
        cms_query($db,'INSERT INTO core_title_index_state(entry_id,mark,gram_count) VALUES(?,?,1)',[$titleId,'']);
        cms_query($db,'INSERT INTO core_title_index_postings(gram,entry_id) VALUES(?,?)',['g:fixture',$titleId]);
        cms_query($db,'UPDATE core_title_index_state SET mark=? WHERE entry_id=?',['fixture-copied-readiness',$titleId]);
    });
    $snapPath=$diskRoot.'/snapshot.sqlite3';
    $snapshotReceipt=cms_db_snapshot_file($disk,$snapPath);
    $snapCheck=cms_db_connect($snapPath,true);
    pt_check((int)$disk->query('SELECT count(*) FROM core_title_index_state')->fetchColumn()===1&&
        (int)$disk->query('SELECT count(*) FROM core_title_index_postings')->fetchColumn()===1&&
        (int)$snapCheck->query('SELECT count(*) FROM core_title_index_state')->fetchColumn()===0&&
        (int)$snapCheck->query('SELECT count(*) FROM core_title_index_postings')->fetchColumn()===0&&
        cms_query($snapCheck,'SELECT title FROM core_content_entries WHERE entry_id=?',[$titleId])->fetchColumn()==='Fixture title',
        'physical snapshot clears derived state but preserves canonical material and live index');
    unset($snapCheck);
    pt_check((int)$disk->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===1,'ordinary snapshot leaves source authorization state unchanged');
    $diskData=new CmsPortableDataFixture($diskIds);
    $diskArchive=new CmsPortableArchiveFixture($diskData);
    $keys=sodium_crypto_sign_keypair();
    $secret=sodium_crypto_sign_secretkey($keys);$public=sodium_crypto_sign_publickey($keys);
    sodium_memzero($keys);
    try {
        $sign=static fn(string $bytes): string=>sodium_crypto_sign_detached($bytes,$secret);
        $context=CmsPortableSignedCheckpoint::context($diskData,str_repeat('1',32),str_repeat('2',32),str_repeat('a',64),'sqlite','sqlite');
        $signedZip=$diskRoot.'/signed.zip';$signedJson=$diskRoot.'/signed.json';
        $signed=CmsPortableSignedCheckpoint::createFromSqliteSnapshot($diskData,$snapPath,$snapshotReceipt,
            $signedZip,$signedJson,$context,$public,$sign,$budget,$rowBudget,1);
        $verified=CmsPortableSignedCheckpoint::load($diskData,$signedJson,$public,$context);
        pt_check($verified->bytes===$signed->bytes&&$verified->payload['source_snapshot']===$snapshotReceipt&&
            (fileperms($signedJson)&0777)===0600,'authenticated checkpoint published with exact physical source receipt');
        $manifest=$verified->verifyArchive($diskData,$signedZip,$rowBudget);
        pt_check($manifest['tables']['core_accounts']['count']===1&&$manifest['tables']['core_accounts']['next_id']==='43'&&
            !isset($manifest['tables']['core_user_sessions'])&&$manifest['tables']['mod_avatars__records']['count']===1,
            'ordinary disk source exported without sessions and with durable sequence');
        $target=$diskData->plan->sqliteFixture();
        $result=$verified->restore($diskData,$target,null,$signedZip,$budget,$rowBudget,2);
        pt_check($result===$manifest['tables']&&cms_sqlite_schema_version($target)===CMS_DB_SCHEMA&&
            $target->query("SELECT payload FROM mod_avatars__records WHERE record_key='signed-fixture.json'")->fetchColumn()==='{ "name": "α" }',
            'signed disk checkpoint restores core and module data, with lifecycle receipts');
        pt_check((int)$target->query('SELECT count(*) FROM core_user_sessions')->fetchColumn()===0,'restored target has no live sessions');
        pt_check(cms_file_measure_regular($snapPath)===['bytes'=>$snapshotReceipt['bytes'],'sha256'=>$snapshotReceipt['sha256']],
            'physical snapshot remains byte-for-byte unchanged');
        pt_reject(fn()=>$signed->persist($signedJson),'cannot replace signed checkpoint receipt');
        $otherKeys=sodium_crypto_sign_keypair();$otherPublic=sodium_crypto_sign_publickey($otherKeys);sodium_memzero($otherKeys);
        pt_reject(fn()=>CmsPortableSignedCheckpoint::load($diskData,$signedJson,$otherPublic,$context),'wrong independently trusted key rejected');
        foreach(['site_id'=>str_repeat('3',32),'checkpoint_id'=>str_repeat('4',32),'operation_plan_sha256'=>str_repeat('b',64),'target'=>'postgresql'] as $key=>$v) {
            $different=$context;$different[$key]=$v;
            pt_reject(fn()=>CmsPortableSignedCheckpoint::load($diskData,$signedJson,$public,$different),'wrong signed context rejected '.$key);
        }
        $envelope=json_decode($signed->bytes,true,32,JSON_THROW_ON_ERROR);
        $envelope['signature']=str_repeat('0',128);
        pt_reject(fn()=>CmsPortableSignedCheckpoint::verify($diskData,pt_json($envelope),$public,$context),'modified checkpoint signature rejected');
        $otherComposition=new CmsPortableDataFixture(['avatars','sitemap']);
        pt_reject(fn()=>CmsPortableSignedCheckpoint::load($otherComposition,$signedJson,$public,$context),'wrong independently chosen module composition rejected');
        $wrong=$snapshotReceipt;$wrong['sha256']=str_repeat('0',64);
        pt_reject(fn()=>$diskArchive->createFromSqliteSnapshot($snapPath,$wrong,$diskRoot.'/bad.zip',$budget,$rowBudget),'wrong physical receipt rejected');
        pt_check(!file_exists($diskRoot.'/bad.zip'),'invalid source does not publish archive');
        $liveMeta=['schema'=>CMS_DB_SCHEMA]+cms_file_measure_regular($diskRoot.'/source.sqlite3');
        pt_reject(fn()=>$diskArchive->createFromSqliteSnapshot($diskRoot.'/source.sqlite3',$liveMeta,$diskRoot.'/live.zip',$budget,$rowBudget),
            'unsanitized disk source cannot be treated as portable snapshot');
        // A physically admitted read-only source is still not a writable
        // destination. It cannot inherit the fixture's restore authority.
        $snapshot=CmsPortableSqliteSnapshot::open($snapPath,$snapshotReceipt,$diskData->plan);
        pt_reject(fn()=>$verified->restore($diskData,$snapshot->db,null,$signedZip,$budget,$rowBudget),'physical snapshot refused as restore target');
        unset($snapshot);
        // Verify a complete fixture archive signed for the independently
        // selected PostgreSQL target; it must not be used on SQLite.
        $transferContext=CmsPortableSignedCheckpoint::context($full,str_repeat('1',32),str_repeat('5',32),str_repeat('c',64),'sqlite','postgresql');
        $transferSigned=CmsPortableSignedCheckpoint::seal($full,$zipPath,$zipCp,$transferContext,$public,$sign,$rowBudget);
        $transferReceipt=$fullDir.'/transfer-signed.json';$transferSigned->persist($transferReceipt);
        $transferSigned=CmsPortableSignedCheckpoint::load($full,$transferReceipt,$public,$transferContext);
        pt_reject(fn()=>$transferSigned->restore($full,$full->plan->sqliteFixture(),null,$zipPath,$budget,$rowBudget),'signed target backend enforced');
        pt_check($transferSigned->verifyArchive($full,$zipPath,$rowBudget)===$zipManifest,'signed fixture archive verified for target transfer');
        if($pg) {
            // Use the ordinary on-disk SQLite source and its sanitized
            // physical snapshot, not another synthetic logical source.
            $diskTransferContext=CmsPortableSignedCheckpoint::context($diskData,str_repeat('1',32),
                str_repeat('6',32),str_repeat('d',64),'sqlite','postgresql');
            $diskTransfer=CmsPortableSignedCheckpoint::seal($diskData,$signedZip,$signed->payload['archive'],
                $diskTransferContext,$public,$sign,$rowBudget,$snapshotReceipt);
            $diskTransferPath=$diskRoot.'/signed-transfer.json';$diskTransfer->persist($diskTransferPath);
            $diskTransfer=CmsPortableSignedCheckpoint::load($diskData,$diskTransferPath,$public,$diskTransferContext);
            $diskReference=$diskData->physical->reference($db);$createdDisk=false;$closedDisk=false;
            try {
                cms_transaction($db,fn(PDO $db)=>$diskData->physical->applyFixtureInside($db));$createdDisk=true;
                $db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT 0');$closedDisk=true;
                pt_check($diskTransfer->restore($diskData,$db,$diskReference,$signedZip,$budget,$rowBudget,2)===$manifest['tables'],
                    'signed ordinary disk source restores into native PostgreSQL candidate');
                pt_check(cms_query($db,"SELECT payload FROM cms_site.mod_avatars__records WHERE record_key='signed-fixture.json'")->fetchColumn()==='{ "name": "α" }',
                    'native PostgreSQL restores exact ordinary module record bytes');
                $reverseZip=$diskRoot.'/reverse.zip';$reverseJson=$diskRoot.'/reverse.json';
                $reverseCp=$diskArchive->create($db,$diskReference,$reverseZip,$budget,$rowBudget,2);
                $reverseContext=CmsPortableSignedCheckpoint::context($diskData,str_repeat('1',32),
                    str_repeat('7',32),str_repeat('e',64),'postgresql','sqlite');
                $reverseSigned=CmsPortableSignedCheckpoint::seal($diskData,$reverseZip,$reverseCp,
                    $reverseContext,$public,$sign,$rowBudget);
                $reverseSigned->persist($reverseJson);
                $reverseSigned=CmsPortableSignedCheckpoint::load($diskData,$reverseJson,$public,$reverseContext);
                $round=$diskData->plan->sqliteFixture();
                pt_check($reverseSigned->restore($diskData,$round,null,$reverseZip,$budget,$rowBudget,1)===$manifest['tables'],
                    'signed native PostgreSQL to SQLite round trip preserves complete logical receipts');
                pt_check($round->query('SELECT login FROM core_accounts')->fetchColumn()==='signed-fixture'&&
                    cms_sqlite_schema_version($round)===CMS_DB_SCHEMA,'reverse target account and lifecycle are usable by native SQLite readers');
                unset($round);
            } finally {
                if($db->inTransaction()) $db->rollBack();
                if($createdDisk) $db->exec('DROP SCHEMA cms_site CASCADE');
                if($closedDisk) $db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT -1');
            }
        }
        $damaged=$diskRoot.'/changed.zip';
        if(!copy($signedZip,$damaged)||!chmod($damaged,0600)) throw new LogicException('Synthetic archive copy failed.');
        file_put_contents($damaged,'changed',FILE_APPEND);
        pt_reject(fn()=>$verified->verifyArchive($diskData,$damaged,$rowBudget),'signed checkpoint detects changed archive bytes');
        chmod($signedJson,0644);
        pt_reject(fn()=>CmsPortableSignedCheckpoint::load($diskData,$signedJson,$public,$context),'unsafe checkpoint receipt permissions rejected');
        chmod($signedJson,0600);
        symlink($signedJson,$diskRoot.'/alias.json');
        pt_reject(fn()=>CmsPortableSignedCheckpoint::load($diskData,$diskRoot.'/alias.json',$public,$context),'symlink checkpoint receipt rejected');
        unlink($diskRoot.'/alias.json');
        unset($target);
    } finally {unset($sign);sodium_memzero($secret);}
} finally {
    unset($disk);
    sps_backup_remove_tree($diskRoot);
}
