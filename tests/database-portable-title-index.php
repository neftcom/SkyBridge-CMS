<?php
// SPDX-License-Identifier: MIT
// Qualify derived search reconstruction after a real independently pinned ZIP
// restore. Core-owned derived rows are never authoritative archive data.
if(!defined('CMS_PORTABLE_TEST_RUN')) exit(2);
require_once dirname(__DIR__).'/system/database/title-index-candidate.php';

function pt_title_index_restored(PDO $db,CmsPortableDataFixture $full,?array $reference): void {
    $root='c-'.str_repeat('d',32);
    $backend=$reference===null?'sqlite':'postgresql';
    $report=cms_rollback_snapshot($db,static function(PDO $db)use($full,$reference,$root): array {
        if($reference===null) $full->plan->verifySqliteInside($db);
        else $full->plan->verifyPostgresqlInside($db,$reference);
        foreach(['core_title_index_state','core_title_index_postings'] as $name)
            pt_check(($full->plan->tables[$name]['mode']??null)==='rebuildable'&&!isset($full->plan->exportedTables()[$name]),
                'core projection owned but not exported as authoritative data');
        $index=CmsTitleIndexCandidate::openPortableFixtureInside($db,$full->plan,$reference);
        $select='e.entry_id,e.title';
        $from=' FROM core_content_entries e WHERE e.type_key=? AND e.thread_id IS NULL';
        $compare=static function(string $q,string $scope,array $ids)use($db,$index,$select,$from): void {
            $want=cms_content_title_page($db,$q,$select,$from,[$scope],'e.entry_id',1,10);
            $got=$index->page($q,$select,$from,[$scope],'e.entry_id',1,10);
            pt_check($got===$want&&array_column($got['items'],'entry_id')===$ids,
                'restored candidate exact title, Unicode translation and reader scope parity');
        };
        $compare('ROOT','portable-test',[$root]);
        $compare('STRASSE','portable-test',[$root]);
        $compare('CAFÉ','portable-test',[$root]);
        $compare('STRASSE','absent-fixture-scope',[]);
        $before=$index->auditPageInside(null,1);
        pt_check($before['counts']['missing']===1&&$before['counts']['more'],'restored data has no inherited readiness');
        $cursor=null;$checked=0;$pages=0;
        do {
            $result=$index->rebuildPageInside($cursor,1);
            $counts=$result['counts'];$checked+=$counts['checked'];++$pages;
            pt_check($counts['missing']===0&&$counts['stale']===0&&$counts['mismatch']===0&&
                $counts['current']+$counts['fallback']===$counts['checked'],'bounded restored page exactly verified');
            $next=$result['next_after'];
            pt_check(!$counts['more']?($next===null):is_string($next)&&($cursor===null||strcmp($next,$cursor)>0),
                'restored projection cursor advances or terminates');
            $cursor=$next;
            if($pages>10) throw new LogicException('Synthetic index rebuild exceeded known fixture size.');
        } while($counts['more']);
        pt_check($checked===2&&$index->verifyInside($root),'complete two-entry restored fixture reconstructed');
        $compare('ROOT','portable-test',[$root]);
        $compare('STRASSE','portable-test',[$root]);
        $compare('CAFÉ','portable-test',[$root]);
        $compare('STRASSE','absent-fixture-scope',[]);
        return ['checked'=>$checked,'pages'=>$pages];
    });
    // Exact base receipt and canonical logical state remain independently
    // verifiable; the caller checks exported bytes after the rollback.
    pt_check(!$db->inTransaction(),'index qualification rolled back');
    cms_rollback_snapshot($db,static function(PDO $db)use($full,$reference): void {
        if($reference===null) $full->plan->verifySqliteInside($db);
        else $full->plan->verifyPostgresqlInside($db,$reference);
    });
    echo 'PORTABLE_TITLE_INDEX_FIXTURE='.pt_json(['backend'=>$backend]+$report).PHP_EOL;
}

/** Test the current physical plan in disposable portable archives. */
function pt_integrated_title_rebuild(PDO $db,CmsPortableDataFixture $data,?array $reference): void {
    $root='c-'.str_repeat('d',32);
    $compare=static function(PDO $db,CmsTitleIndexCandidate $index)use($root): void {
        $select='e.entry_id,e.title';
        $from=' FROM core_content_entries e WHERE e.type_key=? AND e.thread_id IS NULL';
        foreach([['ROOT','portable-test',[$root]],['STRASSE','portable-test',[$root]],
            ['CAFÉ','portable-test',[$root]],['STRASSE','absent-fixture-scope',[]]] as [$q,$scope,$ids]) {
            $want=cms_content_title_page($db,$q,$select,$from,[$scope],'e.entry_id',1,10);
            $got=$index->page($q,$select,$from,[$scope],'e.entry_id',1,10);
            pt_check($got===$want&&array_column($got['items'],'entry_id')===$ids,'integrated exact scoped search');
        }
    };
    cms_rollback_snapshot($db,static function(PDO $db)use($data,$reference,$root,$compare): void {
        $index=CmsTitleIndexCandidate::openPortableFixtureInside($db,$data->plan,$reference);
        foreach(['core_title_index_state','core_title_index_postings'] as $name)
            pt_check($db->query('SELECT 1 FROM '.$name.' LIMIT 1')->fetchColumn()===false,'projection starts empty after restore or fixture creation');
        pt_check(!$index->verifyInside($root),'restored root is not silently marked current');
        $compare($db,$index);
    });
    $cursor=null;$checked=0;$pages=0;
    do {
        $audit=CmsTitleIndexCandidate::portableMaintenancePage($db,$data->plan,$reference,'audit',$cursor,1);
        pt_check($audit['public']['counts']['missing']===1&&$audit['public']['repaired']===0,
            'maintenance audit observes missing state without mutation');
        pt_check(!str_contains(pt_json($audit['public']),'c-'.str_repeat('d',32))&&
            !array_key_exists('private_next_after',$audit['public']),'public maintenance facts omit continuation identity');
        $report=CmsTitleIndexCandidate::portableMaintenancePage($db,$data->plan,$reference,'repair',$cursor,1);
        $c=$report['public']['counts'];$next=$report['private_next_after'];$checked+=$c['checked'];++$pages;
        pt_check($report['public']['before']===$audit['public']['counts']&&$report['public']['repaired']===1,
            'maintenance step repairs only observed missing projection');
        $repeat=CmsTitleIndexCandidate::portableMaintenancePage($db,$data->plan,$reference,'repair',$cursor,1);
        pt_check($repeat['public']['repaired']===0&&$repeat['public']['counts']===$c&&
            $repeat['private_next_after']===$next,'committed maintenance step can be repeated safely');
        pt_check($c['checked']===1&&$c['current']===1&&$c['missing']===0&&$c['stale']===0&&$c['mismatch']===0,
            'integrated bounded reconstruction committed and verified');
        pt_check(!$c['more']?$next===null:is_string($next)&&($cursor===null||strcmp($next,$cursor)>0),
            'integrated cursor advances');
        $cursor=$next;
        if($pages>10) throw new LogicException('Synthetic index rebuild exceeded known fixture size.');
    } while($c['more']);
    pt_check($checked===2&&$pages===2,'all fixture entries reconstructed');
    pt_reject(fn()=>CmsTitleIndexCandidate::portableMaintenancePage($db,$data->plan,$reference,'unknown'), 'unreviewed maintenance operation refused');
    pt_reject(fn()=>CmsTitleIndexCandidate::portableMaintenancePage($db,$data->plan,$reference,'repair',null,129), 'invalid maintenance budget refused');
    cms_rollback_snapshot($db,static function(PDO $db)use($data,$reference,$root,$compare): void {
        $index=CmsTitleIndexCandidate::openPortableFixtureInside($db,$data->plan,$reference);
        pt_check($index->verifyInside($root)&&(int)$db->query('SELECT count(*) FROM core_title_index_state')->fetchColumn()===2,
            'independent transaction sees committed reconstructed index');
        $compare($db,$index);
    });
}

function pt_integrated_title_archives(array $ids,Closure $seedFull,string $dir,int $budget,int $rowBudget,?PDO $pg): void {
    $data=new CmsPortableDataFixture($ids);
    $other=new CmsPortableDataFixture(array_slice($ids,0,-1));
    pt_check($data->plan->sha256!==$other->plan->sha256&&$data->physical->sha256!==$other->physical->sha256,
        'different module compositions carry distinct identities');
    foreach(['core_title_index_state','core_title_index_postings'] as $name)
        pt_check(($data->plan->tables[$name]['mode']??null)==='rebuildable'&&
            !isset($data->plan->exportedTables()[$name]),'derived relation is owned but excluded from the archive');
    $src=$data->plan->sqliteFixture();
    $seedFull($src);
    $wire=$data->export($src,null,$budget);
    pt_integrated_title_rebuild($src,$data,null);
    pt_check($data->export($src,null,$budget)===$wire,'populated projection does not alter canonical export');
    $archive=new CmsPortableArchiveFixture($data);
    $zip=$dir.'/integrated-title-sqlite.zip';
    $receipt=$archive->create($src,null,$zip,$budget,$rowBudget,2);
    $manifest=$archive->verify($zip,$receipt,$rowBudget);
    pt_check(!isset($manifest['tables']['core_title_index_state'])&&!isset($manifest['tables']['core_title_index_postings']),
        'no derived rows in pinned ZIP');
    pt_reject(fn()=>(new CmsPortableArchiveFixture($other))->verify($zip,$receipt,$rowBudget),'wrong physical composition refuses integrated archive');
    $target=$data->plan->sqliteFixture();
    pt_check($archive->restore($target,null,$zip,$receipt,$budget,$rowBudget,1)===$manifest['tables'],'integrated SQLite restore receipts');
    pt_lifecycle_restored($target,$data,null);
    pt_check($data->export($target,null,$budget)===$wire,'integrated SQLite authoritative rows restored');
    pt_integrated_title_rebuild($target,$data,null);
    pt_check($data->export($target,null,$budget)===$wire,'integrated SQLite reconstruction leaves authoritative export unchanged');
    echo "PORTABLE_INTEGRATED_TITLE_INDEX=PASS direction=sqlite-to-sqlite\n";
    if($pg===null) return;
    $ref=$data->physical->reference($pg);$created=false;$closed=false;
    try {
        cms_transaction($pg,fn(PDO $db)=>$data->physical->applyFixtureInside($db));$created=true;
        $pg->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT 0');$closed=true;
        pt_check($archive->restore($pg,$ref,$zip,$receipt,$budget,$rowBudget,2)===$manifest['tables'],
            'integrated SQLite to PostgreSQL authoritative restore');
        pt_lifecycle_restored($pg,$data,$ref);
        pt_integrated_title_rebuild($pg,$data,$ref);
        $pgZip=$dir.'/integrated-title-postgresql.zip';
        $pgReceipt=$archive->create($pg,$ref,$pgZip,$budget,$rowBudget,1);
        $pgManifest=$archive->verify($pgZip,$pgReceipt,$rowBudget);
        pt_check($pgManifest['tables']===$manifest['tables']&&$pgManifest['files']===$manifest['files'],
            'integrated archive rows equal on both engines with populated derived index');
        echo "PORTABLE_INTEGRATED_TITLE_INDEX=PASS direction=sqlite-to-postgresql\n";
        $reverse=$data->plan->sqliteFixture();
        $archive->restore($reverse,null,$pgZip,$pgReceipt,$budget,$rowBudget,1);
        pt_check($data->export($reverse,null,$budget)===$wire,'integrated reverse transfer preserves canonical export');
        pt_lifecycle_restored($reverse,$data,null);
        pt_integrated_title_rebuild($reverse,$data,null);
        pt_check($data->export($reverse,null,$budget)===$wire,'integrated reverse reconstruction leaves canonical rows unchanged');
        echo "PORTABLE_INTEGRATED_TITLE_INDEX=PASS direction=postgresql-to-sqlite\n";
    } finally {
        if($pg->inTransaction()) $pg->rollBack();
        if($created) $pg->exec('DROP SCHEMA cms_site CASCADE');
        if($closed) $pg->exec('ALTER DATABASE cms_adapter_fixture CONNECTION LIMIT -1');
    }
}
