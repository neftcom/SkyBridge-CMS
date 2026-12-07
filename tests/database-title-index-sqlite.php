<?php
// SPDX-License-Identifier: MIT
// File-backed core+index qualification, called by the existing isolated
// interruption runner. No arbitrary path or installed database is accepted.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/database/title-index-candidate.php';
function crash_sqlite_title_index_checks(string $journal): void {
    CmsTitleIndexCandidate::withSqliteFileFixture($journal,
        static function(PDO $db,CmsTitleIndexCandidate $index,PDO $other,CmsTitleIndexCandidate $second,string $file)use($journal): void {
            cms_transaction($db,static function(PDO $db)use($index): void {
                cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture-crash','Index file fixture')");
                cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture-crash','A','en','draft',0,1,1)",[CRASH_ID]);
                cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[CRASH_ID,crash_body('A')]);
                crash_check($index->refreshInside([CRASH_ID])===['indexed'=>1,'fallback'=>0],'file initial committed index');
            });
            $compare=static function(PDO $db,CmsTitleIndexCandidate $index,string $q,array $ids): void {
                $select='e.entry_id,e.title';$from=' FROM core_content_entries e WHERE e.type_key=?';$args=['fixture-crash'];
                $full=cms_content_title_page($db,$q,$select,$from,$args,'e.entry_id',1,10);
                $fast=$index->page($q,$select,$from,$args,'e.entry_id',1,10);
                crash_check($fast===$full&&array_column($fast['items'],'entry_id')===$ids,'file index exact scoped search');
            };
            require_once dirname(__DIR__).'/system/core/db-maintenance.php';
            $readonly=cms_database_adapter('sqlite')->connect(['path'=>$file],true);
            $audit=cms_db_maintenance_report($readonly,true)['title_index'];
            crash_check($audit===['suite'=>1,'checked'=>1,'current'=>1,'missing'=>0,'stale'=>0,'mismatch'=>0,'fallback'=>0,'more'=>false],
                'installed schema read-only diagnostic sees exact projection');
            crash_check(!str_contains(json_encode($audit),CRASH_ID)&&!$readonly->inTransaction(),'public audit has no identity or retained transaction');
            // The writer owns the same reservation as every material write.
            cms_transaction($db,static function(PDO $db)use($index,$other,$second,$compare,$journal): void {
                $index->rebuildPageInside(null,8);
                $denied=false;
                try {cms_transaction($other,static fn(PDO $db)=>crash_write($db,'X'));}
                catch(PDOException $error) {$denied=in_array(cms_database_failure_class($error,$other),['busy','locked'],true);}
                crash_check($denied&&!$other->inTransaction(),'file competing writer refused');
                if($journal==='wal') cms_rollback_snapshot($other,static function(PDO $db)use($second,$compare): void {
                    crash_check($second->verifyInside(CRASH_ID),'WAL committed index visible during rebuild');
                    $compare($db,$second,'A',[CRASH_ID]);
                });
                crash_check($index->verifyInside(CRASH_ID),'file rebuild still exact');
            });
            // WAL readers keep their original snapshot but cannot promote
            // it to a writer after a newer source revision commits.
            if($journal==='wal') {
                $denied=false;
                try {
                    cms_transaction($db,static function(PDO $db)use($index,$other,$compare): void {
                        crash_check($index->verifyInside(CRASH_ID),'WAL old snapshot ready');
                        cms_transaction($other,static fn(PDO $db)=>crash_write($db,'D'));
                        $compare($db,$index,'A',[CRASH_ID]);
                        $index->rebuildPageInside(null,8);
                    });
                } catch(PDOException $error) {$denied=in_array(cms_database_failure_class($error,$db),['busy','locked'],true);}
                crash_check($denied&&!$db->inTransaction(),'WAL stale snapshot cannot publish rebuilt index');
                crash_read($db,'D',2);
                cms_transaction($db,static function(PDO $db)use($index,$compare): void {
                    crash_check(!$index->verifyInside(CRASH_ID),'new source invalidated old index');
                    $compare($db,$index,'D',[CRASH_ID]);$compare($db,$index,'A',[]);
                    $index->rebuildPageInside(null,8);
                    crash_check($index->verifyInside(CRASH_ID),'WAL current snapshot rebuild verifies');
                });
            }
            $prior=$journal==='wal'?'D':'A';$revision=$journal==='wal'?2:1;
            // A real process is killed after the physical trigger has
            // invalidated readiness, before and after the commit boundary.
            crash_kill_child([PHP_BINARY,__DIR__.'/database-crash-recovery.php','--worker',$file,'rollback'],
                $journal==='wal'?static function()use($other,$second,$compare,$prior): void {
                    cms_rollback_snapshot($other,static function(PDO $db)use($second,$compare,$prior): void {
                        crash_check($second->verifyInside(CRASH_ID),'old committed index during interrupted writer');
                        $compare($db,$second,$prior,[CRASH_ID]);
                    });
                }:null);
            crash_read($db,$prior,$revision);
            cms_rollback_snapshot($other,static function(PDO $db)use($second,$compare,$prior): void {
                crash_check($second->verifyInside(CRASH_ID),'rollback retained verified projection');
                $compare($db,$second,$prior,[CRASH_ID]);
            });
            crash_kill_child([PHP_BINARY,__DIR__.'/database-crash-recovery.php','--worker',$file,'commit']);
            crash_read($db,'C',$revision+1);
            $audit=cms_db_maintenance_report($readonly,true)['title_index'];
            crash_check($audit['checked']===1&&$audit['missing']===1&&$audit['current']===0,'installed diagnostic observes committed invalidation');
            unset($readonly);
            cms_transaction($db,static function(PDO $db)use($index,$compare,$prior): void {
                crash_check(!$index->verifyInside(CRASH_ID),'committed write invalidated projection');
                $compare($db,$index,'C',[CRASH_ID]);$compare($db,$index,$prior,[]);
                $index->rebuildPageInside(null,8);
                crash_check($index->verifyInside(CRASH_ID),'interruption rebuild exactly verified');
            });
            cms_rollback_snapshot($other,static function(PDO $db)use($second,$compare): void {
                crash_check($second->verifyInside(CRASH_ID),'other connection sees committed rebuild');
                $compare($db,$second,'C',[CRASH_ID]);
            });
        });
    echo 'DATABASE_TITLE_INDEX_CONCURRENCY=PASS backend=sqlite journal='.$journal.' contention=verified interruption=verified'.PHP_EOL;
}
