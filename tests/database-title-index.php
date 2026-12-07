<?php
// SPDX-License-Identifier: MIT
// Companion of the real two-engine content-read fixture. Candidate tables
// and triggers belong to the baseline; test mutations are rolled back.
require_once dirname(__DIR__).'/system/database/title-index-candidate.php';
function cr_title_index_checks(PDO $db): void {
    $out=cms_rollback_snapshot($db,static function(PDO $db): array {
        $index=CmsTitleIndexCandidate::openFixtureInside($db);
        $type='fixture-title-index';$other='fixture-title-private';
        foreach([$type,$other] as $t) cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$t,$t]);
        $ids=[];$entries=[];$docs=[];
        for($i=1;$i<=512;++$i) {
            $id=cr_id(30000+$i);$ids[]=$id;
            $title=match($i){1=>'Straße',2=>'foo bar',3=>'%',4=>'foo',5=>'Other',6=>'Old title',7=>'Private marker',
                8=>'Café',9=>'Private marker',default=>'Synthetic record '.$i};
            $entries[]=[$id,$i===9?$other:$type,$title,'en','draft',0,1,1];
            $docs[]=[$id,'Fixture'];
        }
        cms_insert_batches($db,'INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES ',$entries);
        cms_insert_batches($db,'INSERT INTO core_content_documents(subject,body) VALUES ',$docs);
        [$one,$two,$three,$four,$five,$six,$seven,$eight,$nine]=$ids;
        foreach([[$four,'de','bar'],[$five,'de',"Cafe\u{301}"]] as $tr)
            cms_query($db,'INSERT INTO core_content_translations(subject,locale,title) VALUES(?,?,?)',$tr);
        $from=' FROM core_content_entries e WHERE e.type_key=? AND e.thread_id IS NULL';
        $select='e.entry_id,e.title';$order='e.entry_id';
        $compare=static function(string $q,int $page=1,int $size=17)use($index,$db,$type,$from,$select,$order): array {
            $full=cms_content_title_page($db,$q,$select,$from,[$type],$order,$page,$size);
            $fast=$index->page($q,$select,$from,[$type],$order,$page,$size);
            cr_check($fast===$full,'candidate exact scoped result '.$q);
            return $fast;
        };
        cr_check(cr_ids($compare('STRASSE'))===[$one],'unindexed entry must match');
        $at=hrtime(true);
        foreach(array_chunk($ids,64) as $batch)
            cr_check($index->refreshInside($batch)===['indexed'=>count($batch),'fallback'=>0],'bounded transactional index build');
        $buildUs=(int)((hrtime(true)-$at)/1000);
        foreach($ids as $id) cr_check($index->verifyInside($id),'exact index set');
        cr_check(cr_ids($compare('foo bar'))===[$two],'multi-title false positive removed');
        cr_check(cr_ids($compare('CAFÉ'))===[$five,$eight],'canonical translation matching');
        cr_check(cr_ids($compare('PRIVATE MARKER'))===[$seven],'original reader scope cannot expand');
        cr_check(cr_ids($compare('%'))===[$three],'punctuation-only exact fallback');
        cr_check(cr_ids($compare(strtoupper($six)))===[$six],'identity included');
        foreach([1,2,PHP_INT_MAX] as $n) $compare('synthetic',$n);
        $compare('');
        [$filter,$args]=$index->filter('STRASSE');
        $plan=cr_query_plan($db,'SELECT '.$select.$from.$filter.' ORDER BY '.$order,[$type,...$args]);
        // Invalidate from the physical tables, including writers that do not
        // pass through the index service. No stale readiness after a mutation.
        $dirty=static fn(string $id): bool=>cms_query($db,'SELECT 1 FROM core_title_index_state WHERE entry_id=?',[$id])->fetchColumn()===false;
        $db->exec('SAVEPOINT title_index_edit');
        cms_query($db,'UPDATE core_content_entries SET title=? WHERE entry_id=?',['New unique title',$six]);
        cr_check($dirty($six)&&cr_ids($compare('new unique'))===[$six],'title write invalidates atomically');
        cr_check($compare('old title')['total']===0,'stale title not returned');
        $index->refreshInside([$six]);cr_check($index->verifyInside($six),'updated projection verified');
        $db->exec('ROLLBACK TO SAVEPOINT title_index_edit');$db->exec('RELEASE SAVEPOINT title_index_edit');
        cr_check($index->verifyInside($six)&&cr_ids($compare('old title'))===[$six],'rollback restores source and projection');
        cms_query($db,'INSERT INTO core_content_translations(subject,locale,title) VALUES(?,?,?)',[$six,'de','inserted translation']);
        cr_check($dirty($six)&&cr_ids($compare('inserted translation'))===[$six],'translation insertion invalidates');
        $index->refreshInside([$six]);
        cms_query($db,'UPDATE core_content_translations SET title=? WHERE subject=? AND locale=?',['changed translation',$six,'de']);
        cr_check($dirty($six)&&cr_ids($compare('changed translation'))===[$six],'translation update invalidates');
        $index->refreshInside([$six]);
        cms_query($db,'DELETE FROM core_content_translations WHERE subject=? AND locale=?',[$six,'de']);
        cr_check($dirty($six)&&$compare('changed translation')['total']===0,'translation deletion invalidates');
        $index->refreshInside([$six]);
        cms_query($db,'UPDATE core_title_index_state SET mark=? WHERE entry_id=?',['incompatible',$one]);
        cr_check(cr_ids($compare('STRASSE'))===[$one]&&!$index->verifyInside($one),'runtime revision mismatch falls back');
        $index->refreshInside([$one]);
        $gram=cms_query($db,'SELECT gram FROM core_title_index_postings WHERE entry_id=? ORDER BY gram LIMIT 1',[$one])->fetchColumn();
        cms_query($db,'DELETE FROM core_title_index_postings WHERE entry_id=? AND gram=?',[$one,$gram]);
        cr_check(!$index->verifyInside($one)&&cr_ids($compare('STRASSE'))===[$one],'missing posting invalidates and falls back');
        $index->refreshInside([$one]);
        cms_query($db,'INSERT INTO core_title_index_postings(gram,entry_id) VALUES(?,?)',['g:!injected!',$one]);
        cr_check(!$index->verifyInside($one)&&cr_ids($compare('STRASSE'))===[$one],'unexpected posting invalidates and falls back');
        // Audit a bounded slice, rebuild only derived data, and prove that
        // a rolled-back repair does not advance its readiness.
        cms_query($db,'DELETE FROM core_title_index_state WHERE entry_id=?',[$two]);
        $audit=$index->auditPageInside(cr_id(30000),8);
        cr_check($audit['counts']===['suite'=>1,'checked'=>8,'current'=>6,'missing'=>1,'stale'=>1,'mismatch'=>0,'fallback'=>0,'more'=>true]&&
            $audit['next_after']===$eight,'exact bounded audit and private continuation');
        $db->exec('SAVEPOINT title_index_repair');
        $fixed=$index->rebuildPageInside(cr_id(30000),8);
        cr_check($fixed['counts']['current']===8&&$fixed['next_after']===$eight,'bounded verified rebuild');
        $db->exec('ROLLBACK TO SAVEPOINT title_index_repair');$db->exec('RELEASE SAVEPOINT title_index_repair');
        cr_check($index->auditPageInside(cr_id(30000),8)===$audit,'repair rollback restores exact readiness');
        $fixed=$index->rebuildPageInside(cr_id(30000),8);
        cr_check($fixed['counts']['current']===8&&$index->verifyInside($one)&&$index->verifyInside($two),'repair exact posting sets');
        $end=$index->auditPageInside($ids[count($ids)-2],8);
        cr_check($end['counts']['checked']===1&&!$end['counts']['more']&&$end['next_after']===null,'last page continuation terminates');
        $empty=$index->auditPageInside($ids[count($ids)-1],8);
        cr_check($empty['counts']['checked']===0&&!$empty['counts']['more']&&$empty['next_after']===null,'empty audit is not site qualification');
        foreach([0,129] as $limit) {
            $denied=false;try {$index->auditPageInside(null,$limit);}catch(InvalidArgumentException $error){$denied=true;}
            cr_check($denied,'audit limit rejected');
        }
        // Restore only authoritative rows, never a previously ready projection.
        // This exercises logical row replay, not the full site backup transport.
        $restoreIds=[$four,$five];
        $savedEntries=cms_query($db,'SELECT entry_id,type_key,title,locale,state,publish_at,created_at,updated_at FROM core_content_entries WHERE entry_id IN (?,?) ORDER BY entry_id',$restoreIds)->fetchAll(PDO::FETCH_NUM);
        $savedDocuments=cms_query($db,'SELECT subject,body FROM core_content_documents WHERE subject IN (?,?) ORDER BY subject',$restoreIds)->fetchAll(PDO::FETCH_NUM);
        $savedTranslations=cms_query($db,'SELECT subject,locale,title,summary,body,revision FROM core_content_translations WHERE subject IN (?,?) ORDER BY subject,locale',$restoreIds)->fetchAll(PDO::FETCH_NUM);
        cr_check(count($savedEntries)===2&&count($savedDocuments)===2&&count($savedTranslations)===2,'restore authoritative row inventory');
        $db->exec('SAVEPOINT title_index_restore_interrupted');
        cms_query($db,'DELETE FROM core_content_entries WHERE entry_id IN (?,?)',$restoreIds);
        cr_check($dirty($four)&&$dirty($five)&&cr_ids($compare('CAFÉ'))===[$eight],'restore deletion invalidates projection');
        $db->exec('ROLLBACK TO SAVEPOINT title_index_restore_interrupted');$db->exec('RELEASE SAVEPOINT title_index_restore_interrupted');
        cr_check($index->verifyInside($four)&&$index->verifyInside($five)&&cr_ids($compare('CAFÉ'))===[$five,$eight],'interrupted logical restore retains prior verified projection');
        cms_query($db,'DELETE FROM core_content_entries WHERE entry_id IN (?,?)',$restoreIds);
        cr_check((int)cms_query($db,'SELECT count(*) FROM core_title_index_postings WHERE entry_id IN (?,?)',$restoreIds)->fetchColumn()===0,'restore has no orphan postings');
        cms_insert_batches($db,'INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES ',$savedEntries);
        cms_insert_batches($db,'INSERT INTO core_content_documents(subject,body) VALUES ',$savedDocuments);
        cms_insert_batches($db,'INSERT INTO core_content_translations(subject,locale,title,summary,body,revision) VALUES ',$savedTranslations);
        cr_check($dirty($four)&&$dirty($five),'replayed source never inherits readiness');
        cr_check(cr_ids($compare('bar'))===[$two,$four]&&cr_ids($compare('CAFÉ'))===[$five,$eight],'replayed translations searchable before rebuild');
        $pending=$index->auditPageInside(cr_id(30000),8);
        cr_check($pending['counts']['missing']===2&&$pending['counts']['current']===6,'replayed projections explicitly missing');
        $restored=$index->rebuildPageInside(cr_id(30000),8);
        cr_check($restored['counts']['current']===8&&$index->verifyInside($four)&&$index->verifyInside($five),'replayed projections rebuilt and verified');
        cr_check(cr_ids($compare('bar'))===[$two,$four]&&cr_ids($compare('CAFÉ'))===[$five,$eight],'restored index preserves exact results');
        if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
            $db->exec('SAVEPOINT title_index_truncate');
            $denied=false;
            try {$db->exec('TRUNCATE TABLE core_title_index_postings');}
            catch(PDOException $error){$denied=(string)$error->getCode()==='0A000';}
            finally {$db->exec('ROLLBACK TO SAVEPOINT title_index_truncate');$db->exec('RELEASE SAVEPOINT title_index_truncate');}
            cr_check($denied,'posting truncate cannot bypass row invalidation');
            cr_check($index->verifyInside($five)&&cr_ids($compare('CAFÉ'))===[$five,$eight],'refused truncate leaves exact projection');
        }
        // Selective repair must not rewrite healthy entries, and a
        // repeated or rolled-back page must not advance hidden state.
        cms_query($db,'DELETE FROM core_title_index_state WHERE entry_id=?',[$two]);
        $db->exec('SAVEPOINT title_index_selective');
        $selective=$index->repairPageInside(cr_id(30000),8);
        cr_check($selective['before']['missing']===1&&$selective['before']['current']===7&&
            $selective['repaired']===1&&$selective['counts']['current']===8&&$selective['next_after']===$eight,'selective repair exact bounded page');
        $db->exec('ROLLBACK TO SAVEPOINT title_index_selective');$db->exec('RELEASE SAVEPOINT title_index_selective');
        cr_check(!$index->verifyInside($two),'selective repair rollback');
        $retry=$index->repairPageInside(cr_id(30000),8);
        cr_check($retry===$selective,'repeat after rollback produces same evidence');
        $again=$index->repairPageInside(cr_id(30000),8);
        cr_check($again['repaired']===0&&$again['before']['current']===8&&$again['counts']['current']===8,
            'already current rows are skipped');
        cms_query($db,'UPDATE core_content_entries SET title=? WHERE entry_id=?',['Later title',$two]);
        $later=$index->repairPageInside($again['next_after'],8);
        cr_check($later['repaired']===0&&!$index->verifyInside($two)&&cr_ids($compare('Later title'))===[$two],
            'continuation does not certify earlier rows after a source write');
        $fresh=$index->repairPageInside(cr_id(30000),8);
        cr_check($fresh['repaired']===1&&$index->verifyInside($two),'new pass repairs earlier invalidation');
        cms_query($db,'DELETE FROM core_content_entries WHERE entry_id=?',[$one]);
        cr_check($dirty($one)&&$compare('STRASSE')['total']===0&&$index->verifyInside($one),'deletion cascades projection');
        cr_check((int)cms_query($db,'SELECT count(*) FROM core_title_index_postings WHERE entry_id=?',[$one])->fetchColumn()===0,'no orphan postings');
        return ['backend'=>CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter?'postgresql':'sqlite',
            'fixture_rows'=>count($ids),'build_us'=>$buildUs,'candidate_plan'=>$plan];
    });
    cr_check(!$db->inTransaction(),'candidate schema rolled back');
    echo 'DATABASE_TITLE_INDEX_CANDIDATE='.json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
}
