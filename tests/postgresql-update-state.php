<?php
// SPDX-License-Identifier: MIT
// Reuse the closed, signed split-role fixture, not an installed database.
if(!defined('CMS_PG_LIFECYCLE_TEST')) exit(2);
require_once dirname(__DIR__).'/system/database/postgresql/update-state.php';

function lc_update_state_checks(PDO $admin,CmsPostgresqlSchemaPlan $plan,CmsPostgresqlSignedReceipt $baseline,
    CmsPostgresqlRoles $roles,array $context,int $account): void {
    $operation=str_repeat('1',32);$offer=str_repeat('2',64);$budget=16*1024*1024;$rowBudget=1024*1024;
    $keys=sodium_crypto_sign_keypair();$secret=sodium_crypto_sign_secretkey($keys);$public=sodium_crypto_sign_publickey($keys);
    sodium_memzero($keys);$sign=static fn(string $wire)=>sodium_crypto_sign_detached($wire,$secret);
    $session=str_repeat('f',64);
    $dir=sys_get_temp_dir().'/cms-pg-state-'.bin2hex(random_bytes(12));
    if(!mkdir($dir,0700)) throw new RuntimeException('Private update evidence fixture required.');
    $path=$dir.'/before.json';
    try {
        // This local credential is intentionally not a portable-transfer row.
        $sessions=(int)$admin->query('SELECT count(*) FROM cms_site.core_user_sessions')->fetchColumn();
        cms_transaction($admin,static fn(PDO $db)=>cms_query($db,
            "INSERT INTO cms_site.core_user_sessions(token_hash,account_id,origin,expires_at) VALUES(?,?,?,?)",
            [$session,$account,'https://fixture.example.test',4102444800]));
        $seal=static fn(PDO $db)=>CmsPostgresqlUpdateState::sealInside($db,$plan,$baseline,$roles,$context,
            $operation,$offer,$public,$sign,$budget,$rowBudget,2);
        $evidence=cms_rollback_snapshot($admin,$seal);
        $state=$evidence->payload['state'];
        lc_check(array_keys($state['tables'])===array_keys($plan->tables)&&
            $state['tables']['core_user_sessions']['rows']===$sessions+1&&isset($state['tables']['core_write_scopes'])&&
            isset($state['sequences']['core_accounts_id_seq']),'update receipt covers full owned data and sequence state');
        lc_check(!str_contains($evidence->bytes,$session)&&
            !str_contains(CmsSignedEvidence::json($evidence->payload),$session),'no session token in receipt');
        $verify=static fn(string $wire,string $op,string $pin)=>CmsPostgresqlUpdateState::verify(
            $wire,$public,$plan,$baseline,$roles,$context,$op,$pin);
        $evidence->persist($path);
        lc_reject(fn()=>$evidence->persist($path),'immutable protected state receipt');
        $loaded=CmsPostgresqlUpdateState::load($path,$public,$plan,$baseline,$roles,$context,$operation,$offer);
        lc_check($loaded->bytes===$evidence->bytes&&(fileperms($path)&0777)===0600,'protected receipt persisted and verified');
        chmod($path,0644);clearstatcache(true,$path);
        lc_reject(fn()=>CmsPostgresqlUpdateState::load($path,$public,$plan,$baseline,$roles,$context,$operation,$offer),
            'unsafe state receipt permissions refused');
        chmod($path,0600);clearstatcache(true,$path);
        $check=static fn(PDO $db)=>$loaded->assertInside($db,$plan,$baseline,$roles,$context,
            $operation,$offer,$budget,$rowBudget,3);
        cms_rollback_snapshot($admin,$check);lc_check(true,'different scan page size has same full-state evidence');
        lc_reject(fn()=>$verify($loaded->bytes,str_repeat('3',32),$offer),'wrong update operation rejected');
        lc_reject(fn()=>$verify($loaded->bytes,$operation,str_repeat('4',64)),'wrong signed offer rejected');
        $modified=json_decode($loaded->bytes,true,32,JSON_THROW_ON_ERROR);
        $modified['signature']=str_repeat('0',128);
        lc_reject(fn()=>$verify(CmsSignedEvidence::json($modified),$operation,$offer),'damaged state signature refused');
        $bad=$loaded->payload;unset($bad['state']['tables']['core_user_sessions']);
        $wire=CmsSignedEvidence::seal($bad,CmsPostgresqlUpdateState::DOMAIN,$public,$sign,CmsPostgresqlUpdateState::MAX_BYTES);
        lc_reject(fn()=>$verify($wire,$operation,$offer),'signed but incomplete state refused');
        foreach([
            "UPDATE cms_site.core_user_sessions SET expires_at=4102444801",
            "UPDATE cms_site.core_accounts SET password_hash='changed-fixture'",
            "UPDATE cms_site.core_write_scopes SET generation=generation+1",
            "ALTER SEQUENCE cms_site.core_accounts_id_seq RESTART WITH 2000"
        ] as $sql) {
            cms_rollback_snapshot($admin,static function(PDO $db) use($sql,$check): void {
                $db->exec($sql);
                lc_reject(fn()=>$check($db),'changed full-state data or sequence rejected');
            });
            cms_rollback_snapshot($admin,$check);
        }
        try {
            cms_rollback_snapshot($admin,static fn(PDO $db)=>CmsPostgresqlUpdateState::captureInside(
                $db,$plan,$baseline,$roles,$context,1,1,1));
            throw new LogicException('State scan unexpectedly exceeded its resource budget.');
        } catch(LengthException $e) {lc_check(!$admin->inTransaction(),'state scan resource bound and rollback');}
        // A metadata-only receipt cannot replace an actual recovery image.
        // This test checks exact rollback evidence after native transactions.
        lc_check(!$admin->inTransaction(),'full-state transaction closed');
        echo 'POSTGRESQL_UPDATE_STATE=PASS tables='.count($state['tables']).' sequences='.count($state['sequences']).PHP_EOL;
    } finally {
        unset($sign);sodium_memzero($secret);
        if($admin->inTransaction()) $admin->rollBack();
        cms_query($admin,'DELETE FROM cms_site.core_user_sessions WHERE token_hash=?',[$session]);
        if(is_file($path)) unlink($path);
        rmdir($dir);
    }
}
