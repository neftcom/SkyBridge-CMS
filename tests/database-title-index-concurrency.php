<?php
// SPDX-License-Identifier: MIT
// Companion of the existing disposable PostgreSQL interruption runner.
// Committed candidate objects are confined to its fresh private schema,
// which the caller drops in finally. No site or remote database is opened.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/database/title-index-candidate.php';

function crash_pg_title_index_checks(PDO $db,string $marker): void {
    crash_pg_marker($db,$marker);
    $index=cms_transaction($db,static function(PDO $db): CmsTitleIndexCandidate {
        $index=CmsTitleIndexCandidate::openFixtureInside($db);
        crash_check($index->refreshInside([CRASH_ID])===['indexed'=>1,'fallback'=>0],'initial committed index');
        return $index;
    });
    $other=crash_pg_connect();
    $other->exec("SET search_path TO cms_site,pg_catalog,pg_temp; SET lock_timeout TO '150ms'");
    crash_pg_marker($other,$marker);
    $page=static function(PDO $db,string $title)use($index): array {
        $select='e.entry_id,e.title';
        $from=' FROM core_content_entries e WHERE e.type_key=?';
        $args=['fixture-crash'];
        $full=cms_content_title_page($db,$title,$select,$from,$args,'e.entry_id',1,10);
        $fast=$index->page($title,$select,$from,$args,'e.entry_id',1,10);
        crash_check($fast===$full,'candidate exact result after contention or interruption');
        return array_column($fast['items'],'entry_id');
    };
    $direct=static function(PDO $db,string $title): void {
        // Deliberately omit the application writer reservation: the physical
        // title trigger must still join the same serializable writer barrier.
        cms_query($db,'UPDATE core_content_entries SET title=?,revision=revision+1 WHERE entry_id=?',[$title,CRASH_ID]);
        cms_query($db,'UPDATE core_content_documents SET body=? WHERE subject=?',[crash_body($title),CRASH_ID]);
    };
    // Two actual connections. The old snapshot must not publish readiness
    // after a newer direct source write invalidates the index.
    $denied=false;
    try {
        cms_transaction($db,static function(PDO $db)use($index,$other,$direct,$page): void {
            crash_check($index->verifyInside(CRASH_ID)&&$page($db,'D')===[CRASH_ID],'old snapshot sees verified title');
            cms_transaction($other,static fn(PDO $db)=>$direct($db,'E'));
            $index->rebuildPageInside(null,8);
        });
    } catch(PDOException $error) {$denied=cms_database_failure_class($error,$db)==='serialization';}
    crash_check($denied&&!$db->inTransaction()&&!$other->inTransaction(),'stale index rebuild refused, no replay');
    crash_read($db,'E',4);
    cms_transaction($db,static function(PDO $db)use($index,$page,$other,$direct): void {
        crash_check(!$index->verifyInside(CRASH_ID)&&$page($db,'E')===[CRASH_ID]&&$page($db,'D')===[],
            'new title uses exact fallback before reconstruction');
        $index->rebuildPageInside(null,8);
        crash_check($index->verifyInside(CRASH_ID),'fresh rebuild verifies');
        $denied=false;
        try {cms_transaction($other,static fn(PDO $db)=>$direct($db,'X'));}
        catch(PDOException $error) {$denied=cms_database_failure_class($error,$other)==='locked';}
        crash_check($denied&&!$other->inTransaction(),'direct writer contends with real index rebuild reservation');
        crash_check($index->verifyInside(CRASH_ID)&&$page($db,'E')===[CRASH_ID],'failed competing write cannot publish stale projection');
    });
    // Missing common writer guard must fail closed even for direct SQL.
    $denied=false;
    try {
        cms_transaction($db,static function(PDO $db)use($direct): void {
            $db->exec("DELETE FROM core_write_scopes WHERE scope_key='legacy'");
            $direct($db,'X');
        });
    } catch(PDOException $error) {$denied=($error->errorInfo[0]??(string)$error->getCode())==='55000';}
    crash_check($denied&&!$db->inTransaction(),'missing guard refuses source write and rolls back');
    crash_read($db,'E',4);
    // Reuse the runner's exact-child process barrier to interrupt a source
    // mutation after trigger invalidation and before transaction commit.
    unset($other);
    crash_kill_child([PHP_BINARY,__DIR__.'/database-crash-recovery.php','--pg-worker',$marker,'rollback'],
        static function()use($db,$index,$page): void {
            cms_rollback_snapshot($db,static function(PDO $db)use($index,$page): void {
                crash_check($index->verifyInside(CRASH_ID)&&$page($db,'E')===[CRASH_ID],
                    'concurrent reader sees previous committed source and projection');
            });
        });
    crash_read($db,'E',4);
    cms_rollback_snapshot($db,static function(PDO $db)use($index,$page): void {
        crash_check($index->verifyInside(CRASH_ID)&&$page($db,'E')===[CRASH_ID],'interrupted source mutation retains readiness');
    });
    crash_kill_child([PHP_BINARY,__DIR__.'/database-crash-recovery.php','--pg-worker',$marker,'commit']);
    crash_read($db,'C',5);
    cms_transaction($db,static function(PDO $db)use($index,$page): void {
        crash_check(!$index->verifyInside(CRASH_ID)&&$page($db,'C')===[CRASH_ID]&&$page($db,'E')===[],
            'committed source mutation invalidates readiness across child exit');
        $index->rebuildPageInside(null,8);
        crash_check($index->verifyInside(CRASH_ID)&&$page($db,'C')===[CRASH_ID],'interruption recovery rebuild verified');
    });
    echo "DATABASE_TITLE_INDEX_CONCURRENCY=PASS backend=postgresql stale_snapshot=refused contention=verified missing_guard=refused interruption=verified\n";
}
