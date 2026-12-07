<?php
// SPDX-License-Identifier: MIT
// Part of the native portable database qualification runner.
if(!defined('CMS_PORTABLE_TEST_RUN')) exit(2);
$p=new CmsPortableDataFixture();$src=CmsPortableDataFixture::sqliteFixture();
$binary="\x00\xff\x80\n\x00".str_repeat('abc',100);$hash=hash('sha256',$binary);$scope=str_repeat('a',64);
cms_transaction($src,static function(PDO $db) use($binary,$hash,$scope): void {
    $create=static fn(string $login)=>cms_insert_id($db,'INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES(?,?,?,?)',[$login,$login.'@example.test','fixture',4102444800]);
    $create('deleted-one');$db->exec('DELETE FROM core_accounts');
    $create('active');$create('deleted-three');$db->exec("DELETE FROM core_accounts WHERE login='deleted-three'");
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,revision,updated_at) VALUES('core','fixture.json','json',?,1,1)",['{ "number": 9007199254740993, "text": "é" }']);
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,revision,updated_at) VALUES('core','fixture.rows','rows','',1,1)");
    cms_query($db,"INSERT INTO core_record_rows VALUES('core','fixture.rows','01',0,?)",['{ "name": "α" }']);
    cms_query($db,"INSERT INTO mod_avatars__records(space,record_key,format,payload,revision,updated_at) VALUES('module:avatars','fixture.json','json',?,1,1)",['{ "avatar": "🌙" }']);
    cms_query($db,"INSERT INTO mod_avatars__records(space,record_key,format,payload,revision,updated_at) VALUES('module:avatars','fixture.rows','rows','',1,1)");
    cms_query($db,"INSERT INTO mod_avatars__record_rows VALUES('module:avatars','fixture.rows','1',0,?)",['{}']);
    cms_query($db,'INSERT INTO core_file_payloads VALUES(?,?)',[$hash,strlen($binary)]);
    cms_query($db,'INSERT INTO core_file_payload_chunks VALUES(?,0,unhex(?))',[$hash,bin2hex($binary)]);
    cms_query($db,"INSERT INTO mod_sitemap__connections(scope,origin,provider,property,revision,enabled,updated_at) VALUES(?,'https://example.test','bing','https://example.test/',1,1,1)",[$scope]);
    $insert=static fn(string $key)=>cms_query($db,"INSERT INTO mod_sitemap__attempts(attempt_id,scope,connection_revision,action,source,request_key,created_at) VALUES(?,?,1,'monitor','manual',?,1)",[$key,$scope,$key]);
    foreach(['b','c','d'] as $letter) {$insert(str_repeat($letter,32));$db->exec('DELETE FROM mod_sitemap__attempts');}
});
// An implicit empty temp schema is harmless; a shadow relation or any
// attachment, even in memory, must still be refused.
$src->query('SELECT 1 FROM temp.sqlite_schema LIMIT 1')->closeCursor();
cms_query($src,"INSERT INTO core_records(space,record_key,format,payload,revision,updated_at)
    VALUES('private','events/title-index-repair.json','json','{}',1,1)");
pt_reject(fn()=>$p->export($src,null,$budget),'partial transfer rejects local repair grant');
cms_query($src,"DELETE FROM core_records WHERE space='private' AND record_key='events/title-index-repair.json'");
$wire=$p->export($src,null,$budget);$e=json_decode($wire,true,32,JSON_THROW_ON_ERROR);
$src->exec('CREATE TEMP TABLE core_records(id INTEGER)');
pt_reject(fn()=>$p->export($src,null,$budget),'temporary object shadowing refused');
$src->exec('DROP TABLE temp.core_records');
$src->exec("ATTACH DATABASE ':memory:' AS other_fixture");
pt_reject(fn()=>$p->export($src,null,$budget),'attached database refused');
$src->exec('DETACH DATABASE other_fixture');
$unregistered=cms_database_adapter('sqlite')->reference();
pt_reject(fn()=>$p->export($unregistered,null,$budget),'unregistered memory database refused');
unset($unregistered);
pt_check($e['body']['tables']['core_accounts']['next_id']==='4'&&$e['body']['tables']['mod_sitemap__attempts']['next_id']==='4'&&
    $e['body']['tables']['mod_sitemap__attempts']['count']===0,'deleted identity floors, including empty module table');
pt_check($wire===$p->export($src,null,$budget),'stable canonical encoding');
$dst=CmsPortableDataFixture::sqliteFixture();$seqBefore=$dst->query('SELECT * FROM sqlite_sequence ORDER BY name')->fetchAll();
pt_reject(fn()=>$p->restore($dst,null,$wire."\n",$budget),'noncanonical envelope');
$bad=$e;$bad['body']['tables']['core_accounts']['count']=0;
pt_reject(fn()=>$p->restore($dst,null,pt_reseal($bad),$budget),'tampered row count');
$bad=$e;$bad['body']['contract']['schema']++;
pt_reject(fn()=>$p->restore($dst,null,pt_reseal($bad),$budget),'wrong schema');
$bad=$e;$bad['body']['tables']['core_accounts']['next_id']='2';
pt_reject(fn()=>$p->restore($dst,null,pt_reseal($bad),$budget),'rewound identity floor');
$bad=$e;$bad['body']['tables']['core_accounts']['next_id']='9223372036854775808';
pt_reject(fn()=>$p->restore($dst,null,pt_reseal($bad),$budget),'out of range identity');
pt_reject(fn()=>$p->restore($dst,null,$wire,10),'budget refused before writes');
$rows=$e['body']['tables']['core_file_payload_chunks']['rows'];$r=json_decode($rows[0],true);
$r[2]=str_repeat('ab',strlen($binary));$rows[0]=pt_json($r);$damaged=pt_rows($e,'core_file_payload_chunks',$rows);
pt_reject(fn()=>$p->restore($dst,null,$damaged,$budget),'re-sealed corrupt file must fail byte-level hash');
pt_check(!$dst->inTransaction()&&(int)$dst->query('SELECT count(*) FROM core_accounts')->fetchColumn()===0&&
    (int)$dst->query('SELECT count(*) FROM mod_avatars__records')->fetchColumn()===0&&
    $dst->query('SELECT * FROM sqlite_sequence ORDER BY name')->fetchAll()===$seqBefore,'late error rolls back rows and identity state');
$r=$p->restore($dst,null,$wire,$budget);
pt_check($p->export($dst,null,$budget)===$wire&&$r['core_accounts']['next_id']==='4','SQLite round trip and byte equality');
pt_reject(fn()=>$p->restore($dst,null,$wire,$budget),'existing destination refused');
pt_check($p->export($src,null,$budget)===$wire,'source remains unchanged');
$dir=sys_get_temp_dir().'/cms-portable-fixture-'.bin2hex(random_bytes(16));
if(!mkdir($dir,0700)) throw new RuntimeException('Private checkpoint directory unavailable.');
$path=$dir.'/checkpoint.json';
try {
    $cp=$p->checkpoint($src,null,$path,$budget);
    pt_check((fileperms($path)&0777)===0600&&$cp['bytes']===strlen($wire)&&$cp['sha256']===hash('sha256',$wire),'private exact checkpoint persisted');
    pt_reject(fn()=>$p->checkpoint($src,null,$path,$budget),'checkpoint never replaced');
    $diskTarget=CmsPortableDataFixture::sqliteFixture();
    $wrong=$cp;$wrong['sha256']=str_repeat('0',64);
    pt_reject(fn()=>$p->restoreCheckpoint($diskTarget,null,$path,$wrong,$budget),'external checkpoint receipt mismatch');
    chmod($path,0644);
    pt_reject(fn()=>$p->restoreCheckpoint($diskTarget,null,$path,$cp,$budget),'unprotected checkpoint refused');
    chmod($path,0600);
    $alias=$dir.'/alias.json';symlink($path,$alias);
    pt_reject(fn()=>$p->restoreCheckpoint($diskTarget,null,$alias,$cp,$budget),'symlink checkpoint refused');
    unlink($alias);
    $tampered=$wire;$tampered[0]='[';file_put_contents($path,$tampered);
    pt_reject(fn()=>$p->restoreCheckpoint($diskTarget,null,$path,$cp,$budget),'changed checkpoint bytes refused');
    pt_check((int)$diskTarget->query('SELECT count(*) FROM core_accounts')->fetchColumn()===0,'disk errors precede writes');
    // A changed file remains evidence of the failed attempt. Create a new
    // independent point instead of overwriting it.
    $nextPath=$dir.'/verified.json';$fresh=$p->checkpoint($src,null,$nextPath,$budget);
    $p->restoreCheckpoint($diskTarget,null,$nextPath,$fresh,$budget);
    pt_check($p->export($diskTarget,null,$budget)===$wire,'checkpoint restores exact bytes and counters');
} finally {
    foreach(glob($dir.'/*')?:[] as $file) unlink($file);
    rmdir($dir);
}
if($pg) {
    $socket=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');$user=getenv('CMS_TEST_PG_USER');
    if(!is_string($socket)||!str_starts_with($socket,'/')||!is_string($port)||!ctype_digit($port)||!is_string($user))
        throw new LogicException('Disposable local PostgreSQL configuration required.');
    $db=cms_database_adapter('postgresql')->connect(['host'=>$socket,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$user]);
    $reference=$p->physical->reference($db);$created=false;$closed=false;
    try {
        cms_transaction($db,fn(PDO $db)=>$p->physical->applyFixtureInside($db));$created=true;
        pt_reject(fn()=>$p->restore($db,$reference,$wire,$budget),'open admission refused');
        $db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT 0');$closed=true;
        pt_reject(fn()=>$p->restore($db,$reference,$damaged,$budget),'late file corruption rolls back PostgreSQL');
        pt_check(!$db->inTransaction()&&(int)$db->query('SELECT count(*) FROM cms_site.core_accounts')->fetchColumn()===0&&
            (int)$db->query('SELECT count(*) FROM cms_site.mod_avatars__records')->fetchColumn()===0&&
            (int)$db->query('SELECT last_value FROM cms_site.core_accounts_id_seq')->fetchColumn()===1&&
            $db->query('SELECT is_called FROM cms_site.core_accounts_id_seq')->fetchColumn()===false,'PostgreSQL rows and transactional sequence restart roll back');
        $p->restore($db,$reference,$wire,$budget);
        $pgWire=$p->export($db,$reference,$budget);$pgData=json_decode($pgWire,true,32,JSON_THROW_ON_ERROR);
        pt_check($pgData['body']['source']==='postgresql'&&$pgData['body']['tables']===$e['body']['tables'],'SQLite to PostgreSQL exact rows, bytes and deleted floors');
        $round=CmsPortableDataFixture::sqliteFixture();$p->restore($round,null,$pgWire,$budget);
        pt_check($p->export($round,null,$budget)===$wire,'PostgreSQL to SQLite round trip');
        $id=cms_transaction($db,static fn(PDO $db)=>cms_insert_id($db,"INSERT INTO cms_site.core_accounts(login,email,password_hash,created_at) VALUES('generated','g@example.test','fixture',1)",[]));
        pt_check($id===4,'first PostgreSQL identity after transfer');
        $id=cms_transaction($round,static fn(PDO $db)=>cms_insert_id($db,"INSERT INTO core_accounts(login,email,password_hash,created_at) VALUES('generated','g@example.test','fixture',1)",[]));
        pt_check($id===4,'first SQLite identity after reverse transfer');
        $q=cms_query($db,"INSERT INTO cms_site.mod_sitemap__attempts(attempt_id,scope,connection_revision,action,source,request_key,created_at) VALUES(?,?,1,'monitor','manual',?,1) RETURNING sequence",[str_repeat('e',32),$scope,str_repeat('e',32)]);
        pt_check((int)$q->fetchColumn()===4,'module identity preserved');$q->closeCursor();
    } finally {
        if($db->inTransaction()) $db->rollBack();
        if($created) $db->exec('DROP SCHEMA cms_site CASCADE');
        if($closed) $db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT -1');
    }
}
