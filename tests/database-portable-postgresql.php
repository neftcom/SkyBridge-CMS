<?php
// SPDX-License-Identifier: MIT
// Part of the native portable database qualification runner.
if(!defined('CMS_PORTABLE_TEST_RUN')) exit(2);
    if($pg) {
        // The preceding partial test removed its own schema. Reuse its
        // restricted local owner connection, never a site or remote database.
        $reference=$full->physical->reference($db);$created=false;$closed=false;
        try {
            cms_transaction($db,fn(PDO $db)=>$full->physical->applyFixtureInside($db));$created=true;
            pt_reject(fn()=>$full->restoreCheckpoint($db,$reference,$fullPath,$fullCp,$budget),'complete PostgreSQL restore refuses open admission');
            $db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT 0');$closed=true;
            $pgEmpty=$full->export($db,$reference,$budget);
            foreach($badFull as [$badPath,$badCp,$name]) {
                pt_reject(fn()=>$full->restoreCheckpoint($db,$reference,$badPath,$badCp,$budget),'PostgreSQL complete restore refuses '.$name);
                pt_check(!$db->inTransaction()&&$full->export($db,$reference,$budget)===$pgEmpty,'PostgreSQL schema, data and counters rolled back after '.$name);
            }
            foreach($badArchives as [$badZip,$badReceipt,$name]) {
                pt_reject(fn()=>$archive->restore($db,$reference,$badZip,$badReceipt,$budget,$rowBudget,2),'PostgreSQL streamed restore refuses '.$name);
                pt_check(!$db->inTransaction()&&$full->export($db,$reference,$budget)===$pgEmpty,
                    'PostgreSQL streamed restore rolls back schema, rows and sequence floors after '.$name);
            }
            pt_lifecycle_empty($db,true);
            $restored=$archive->restore($db,$reference,$zipPath,$zipCp,$budget,$rowBudget,2);
            pt_check($restored===$zipManifest['tables'],'SQLite ZIP to PostgreSQL exact streamed receipts');
            $pgLifecycle=pt_lifecycle_restored($db,$full,$reference);
            pt_title_index_restored($db,$full,$reference);
            pt_check($pgLifecycle['logical_receipts_sha256']===$sqliteLifecycle['logical_receipts_sha256'],
                'same current logical module receipt digest on both engines');
            $pgFull=json_decode($full->export($db,$reference,$budget),true,32,JSON_THROW_ON_ERROR)['body'];
            pt_check($pgFull['source']==='postgresql'&&$pgFull['tables']===$fullData['tables'],'complete SQLite to PostgreSQL exact logical reconstruction');
            $pgZip=$fullDir.'/postgresql.zip';
            $pgZipCp=$archive->create($db,$reference,$pgZip,$budget,$rowBudget,2);
            $pgZipManifest=$archive->verify($pgZip,$pgZipCp,$rowBudget);
            pt_check($pgZipManifest['source']==='postgresql'&&$pgZipManifest['tables']===$zipManifest['tables']&&
                $pgZipManifest['files']===$zipManifest['files'],'streamed logical members are identical on both backends and across page sizes');
            pt_reject(fn()=>cms_transaction($db,fn(PDO $db)=>$db->exec('UPDATE cms_site.core_paid_uses SET used_at=100')),'PostgreSQL immutable trigger reinstated');
            $pgPath=$fullDir.'/postgresql.json';$pgCp=$full->checkpoint($db,$reference,$pgPath,$budget);
            $reverse=$full->plan->sqliteFixture();
            $archive->restore($reverse,null,$pgZip,$pgZipCp,$budget,$rowBudget,1);
            pt_check($full->export($reverse,null,$budget)===$fullWire,'complete PostgreSQL to SQLite round trip');
            pt_check(pt_lifecycle_restored($reverse,$full,null)===$sqliteLifecycle,
                'reverse restore reconstructs native SQLite lifecycle rather than copying PostgreSQL object hashes');
            pt_title_index_restored($reverse,$full,null);
            pt_check($full->export($reverse,null,$budget)===$fullWire,'reverse index rehearsal leaves exact logical rows unchanged');
            // Allocate and delete real identities on PostgreSQL, including
            // all seven library tables, then restore their floors to SQLite.
            $grant=cms_transaction($db,static function(PDO $db): int {
                $q=cms_query($db,"INSERT INTO cms_site.core_workspace_grants(workspace_id,scope_id,principal,account_id,mask)
                    VALUES(?,?,'account',7,1) RETURNING grant_id",[str_repeat('1',32),str_repeat('b',32)]);
                $id=(int)$q->fetchColumn();$q->closeCursor();
                cms_query($db,'DELETE FROM cms_site.core_workspace_grants WHERE grant_id=?',[$id]);return $id;
            });
            pt_check($grant===43,'PostgreSQL grants continue restored floor');
            $pgBurn=$libraryBurn?pt_library_burn($db,false):[];
            foreach($pgBurn as $table=>$id)
                pt_check($id===$libraryBurn[$table]+1,'PostgreSQL library continues restored identity '.$table);
            $floorPath=$fullDir.'/identity-floor.json';$floorCp=$full->checkpoint($db,$reference,$floorPath,$budget);
            $floorData=json_decode($full->export($db,$reference,$budget),true,32,JSON_THROW_ON_ERROR)['body']['tables'];
            $floorZip=$fullDir.'/identity-floor.zip';
            $floorZipCp=$archive->create($db,$reference,$floorZip,$budget,$rowBudget,2);
            $nextTarget=$full->plan->sqliteFixture();
            $archive->restore($nextTarget,null,$floorZip,$floorZipCp,$budget,$rowBudget,1);
            pt_check(json_decode($full->export($nextTarget,null,$budget),true,32,JSON_THROW_ON_ERROR)['body']['tables']===$floorData,
                'all deleted PostgreSQL floors restored to SQLite');
            $q=cms_query($nextTarget,"INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,mask)
                VALUES(?,?,'account',7,1) RETURNING grant_id",[str_repeat('1',32),str_repeat('b',32)]);
            pt_check((int)$q->fetchColumn()===$grant+1,'SQLite grant identity never reused');$q->closeCursor();
            if($pgBurn) foreach(pt_library_burn($nextTarget,false) as $table=>$id)
                pt_check($id===$pgBurn[$table]+1,'SQLite library identity never reused '.$table);
        } finally {
            if($db->inTransaction()) $db->rollBack();
            if($created) $db->exec('DROP SCHEMA cms_site CASCADE');
            if($closed) $db->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT -1');
        }
    }
