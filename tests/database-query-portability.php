<?php
// SPDX-License-Identifier: MIT
// Included by the native two-engine content-read acceptance fixture.
require_once dirname(__DIR__).'/system/core/content-search.php';
require_once dirname(__DIR__).'/system/core/diagnostics/database-smoke.php';

// Native synthetic fixture only; no EXPLAIN ANALYZE or live-site plans.
function cr_query_plan(PDO $db,string $sql,array $args): array {
    $pg=CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter;
    $q=cms_query($db,($pg?'EXPLAIN (FORMAT JSON) ':'EXPLAIN QUERY PLAN ').$sql,$args);
    try {
        if(!$pg) {
            $details=array_column($q->fetchAll(),'detail');
            cr_check($details!==[]&&!in_array('', $details,true),'SQLite query plan present');
            return $details;
        }
        $plan=json_decode((string)$q->fetchColumn(),true,128,JSON_THROW_ON_ERROR);
        cr_check(is_array($plan[0]['Plan']??null),'PostgreSQL JSON query plan present');
        $nodes=[];$pending=[$plan[0]['Plan']];
        while($pending) {
            $node=array_pop($pending);
            $nodes[]=implode(' ',array_filter([$node['Node Type']??null,$node['Relation Name']??null,$node['Index Name']??null],'is_string'));
            foreach($node['Plans']??[] as $child) $pending[]=$child;
        }
        return $nodes;
    } finally {$q->closeCursor();}
}
function cr_query_timings(callable $run): array {
    $us=[];
    for($i=0;$i<9;++$i) {
        $at=hrtime(true);$run();$elapsed=max(0,(int)((hrtime(true)-$at)/1000));
        if($i>0) $us[]=$elapsed;
    }
    sort($us,SORT_NUMERIC);
    return ['samples'=>count($us),'median_us'=>(int)(($us[3]+$us[4])/2),'max_us'=>$us[7]];
}
function cr_query_fixture_plans(PDO $db): array {
    $out=[];
    foreach(cms_diag_smoke_queries() as $key=>$sql)
        $out[$key]=cr_query_plan($db,$sql,[CMS_DIAG_SMOKE_LIMIT]);
    [$where,$args]=cms_content_union_predicate($db,[['type'=>'fixture-title-search']],false);
    [$from,$bind]=cms_content_predicate_entries_from($where,$args,'de',[cr_id(1001)]);
    $out['constructor-point']=cr_query_plan($db,'SELECT e.entry_id'.$from,$bind);
    return $out;
}
function cr_query_fixture_transactions(PDO $db): array {
    $type='fixture-read';$original=cms_content_type($db,$type)['title'];
    $rollback=cr_query_timings(static function() use($db,$type,$original): void {
        cms_rollback_snapshot($db,static function(PDO $db) use($type): void {
            cr_check(cms_query($db,'UPDATE core_content_types SET title=? WHERE type_key=?',['Rollback fixture',$type])->rowCount()===1,'timed rollback writer');
        });
        cr_check(!$db->inTransaction()&&cms_content_type($db,$type)['title']===$original,'timed rollback restored row');
    });
    $commit=cr_query_timings(static function() use($db,$type,$original): void {
        cms_transaction($db,static function(PDO $db) use($type,$original): void {
            cr_check(cms_query($db,'UPDATE core_content_types SET title=? WHERE type_key=?',['Commit fixture',$type])->rowCount()===1,'timed commit writer');
            cr_check(cms_query($db,'UPDATE core_content_types SET title=? WHERE type_key=?',[$original,$type])->rowCount()===1,'timed commit restores fixture value');
        });
        cr_check(!$db->inTransaction()&&cms_content_type($db,$type)['title']===$original,'timed committed transaction closed');
    });
    return ['rollback'=>$rollback,'commit'=>$commit];
}
function cr_query_portability_checks(PDO $db): void {
    $measurements=cms_rollback_snapshot($db,static function(PDO $db): array {
        $type='fixture-title-search';
        cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,'Search fixture']);
        $expected=[];
        for($i=0;$i<390;++$i) {
            $id=cr_id(1000+$i);$title=$i%7===0?'Straße':'Other';
            cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,'en','draft',0,1,1)",[$id,$type,$title]);
            if($i%11===0) cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','STRASSE')",[$id]);
            if($i%7===0||$i%11===0) $expected[]=$id;
        }
        cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de',?)",[cr_id(1001),"Cafe\u{301}"]);
        $page=static fn(string $q,int $number=1,int $size=19)=>cms_content_title_page($db,$q,'e.entry_id,e.title',
            ' FROM core_content_entries e WHERE e.type_key=? AND e.thread_id IS NULL',[$type],'e.entry_id',$number,$size);
        foreach([1,2,PHP_INT_MAX] as $n) {
            $r=$page('strasse',$n);$w=cms_page_window(count($expected),$n,19);
            cr_check(cr_ids($r)===array_slice($expected,$w['offset'],19)&&$r['total']===count($expected)&&$r['number']===$w['number'],'Unicode title batch, deduplication and exact paging');
        }
        cr_check(cr_ids($page('CAFÉ'))===[cr_id(1001)],'canonical translation title');
        cr_check(cr_ids($page(strtoupper(cr_id(1002))))===[cr_id(1002)],'canonical ID search');
        cr_check($page('%_')['total']===0&&$page('')['total']===390,'literal wildcards and empty search');
        // Compare an isolated portable gram candidate query with the live
        // exact title scan. A future persistent projection must satisfy the
        // same completeness, identity and final verification constraints.
        $db->exec('CREATE TEMP TABLE cms_title_gram_probe(gram TEXT NOT NULL,entry_id TEXT NOT NULL,PRIMARY KEY(gram,entry_id))');
        $rows=cms_query($db,'SELECT entry_id,title FROM core_content_entries WHERE type_key=?',[$type])->fetchAll();
        $translations=cms_query($db,'SELECT t.entry_id,t.title FROM core_content_translations t JOIN core_content_entries e USING(entry_id) WHERE e.type_key=?',[$type])->fetchAll();
        $postings=[];
        foreach(array_merge($rows,$translations) as $r) {
            foreach(array_unique([...cms_search_index_grams($r['entry_id']),...cms_search_index_grams($r['title'])]) as $gram)
                $postings[$r['entry_id']][$gram]=true;
        }
        foreach($postings as $id=>$grams) {
            $batch=[];foreach(array_keys($grams) as $gram) $batch[]=[$gram,$id];
            cms_insert_batches($db,'INSERT INTO cms_title_gram_probe(gram,entry_id) VALUES ',$batch);
        }
        foreach(['strasse','CAFÉ',strtoupper(cr_id(1002)),'%_'] as $query) {
            $grams=cms_search_title_candidate_grams($query);
            if(!$grams) {cr_check($query==='%_','gramless substring requires exact fallback');continue;}
            $in=implode(',',array_fill(0,count($grams),'?'));
            $candidate=cms_query($db,'SELECT entry_id FROM cms_title_gram_probe WHERE gram IN ('.$in.') GROUP BY entry_id HAVING count(*)=? ORDER BY entry_id',[...$grams,count($grams)])->fetchAll(PDO::FETCH_COLUMN);
            $result=cr_ids($page($query,1,390));
            cr_check(!array_diff($result,$candidate),'portable indexed title candidates have no false negatives');
            $filtered=[];
            foreach(cms_content_title_rows($db,array_filter($rows,static fn($r)=>in_array($r['entry_id'],$candidate,true)),cms_search_title_fold($query)) as $row) $filtered[]=$row['entry_id'];
            sort($filtered,SORT_STRING);
            cr_check($filtered===$result,'exact title verification removes gram false positives');
        }
        $db->exec('DROP TABLE cms_title_gram_probe');
        $db->exec('CREATE TEMP TABLE cms_portability_probe(id INTEGER PRIMARY KEY,record_key TEXT,payload TEXT)');
        $key=str_repeat('ab',16).'.dat';
        foreach([[$key,'{"targets":{"mail":{"state":"ready"}}}'],[strtoupper($key),'{}'],[$key,'{broken'],[$key,'{"targets":{"mail":{"state":1}}}']] as $i=>$row)
            cms_query($db,'INSERT INTO cms_portability_probe VALUES(?,?,?)',[$i,...$row]);
        $keySql=cms_database_hex_key_sql($db,'record_key',32,'.dat');
        $state=cms_database_json_text_sql($db,'payload',['targets','mail','state'],true);
        cr_check(array_map('intval',cms_query($db,"SELECT id FROM cms_portability_probe WHERE $keySql AND $state='ready' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN))===[0],'nested guarded JSON and exact record identity');
        cr_check((int)cms_query($db,'SELECT octet_length(?)',['Карта'])->fetchColumn()===10,'UTF-8 byte budget');
        $object=cms_database_json_object_sql($db,'payload','module_output');
        foreach([null,'{}','{"module_output":{}}','{"module_output":{"output:content-blocks:body":"0"}}',
            '{"module_output":null}','{"module_output":[]}','{"module_output":"{}"}','[]','{broken'] as $i=>$raw) {
            cms_query($db,'INSERT INTO cms_portability_probe VALUES(?,?,?)',[10+$i,$key,$raw]);
            $value=cms_query($db,"SELECT $object FROM cms_portability_probe WHERE id=?",[10+$i])->fetchColumn();
            $expectedPolicy=$i<3?[]:($i===3?['output:content-blocks:body'=>'0']:null);
            cr_check(($value===null?null:json_decode($value,true,32,JSON_THROW_ON_ERROR))===$expectedPolicy,'portable object policy projection '.$i);
        }
        $db->exec('DROP TABLE cms_portability_probe');
        $plans=cr_query_fixture_plans($db);
        $timing=cr_query_timings(static function() use($page,$expected): void {
            $r=$page('strasse',1,19);
            cr_check($r['total']===count($expected)&&cr_ids($r)===array_slice($expected,0,19),'timed Unicode query exact result');
        });
        return ['plans'=>$plans,'search'=>$timing,'search_fixture_rows'=>390];
    });
    cr_check(!$db->inTransaction(),'portable query fixture rolled back');
    $measurements['transactions']=cr_query_fixture_transactions($db);
    $measurements['backend']=CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter?'postgresql':'sqlite';
    echo 'DATABASE_QUERY_FIXTURE='.json_encode($measurements,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
}

// Explicit synthetic workload; 10k and 100k in native CI, 1M by operator
// request. No site connection or real records are used. Each tier rolls back
// independently; statistics and plan details belong to the disposable DB.
function cr_scale_limit(): int {
    $raw=getenv('CMS_TEST_DB_SCALE_ROWS');
    if($raw===false||$raw==='') return 0;
    if(!in_array($raw,['10000','100000','1000000'],true))
        throw new InvalidArgumentException('Scale rows must be 10000, 100000 or 1000000.');
    return (int)$raw;
}
function cr_scale_seed(PDO $db,int $rows): void {
    $type='fixture-title-scale';
    cms_query($db,'INSERT INTO core_content_types(type_key,title) VALUES(?,?)',[$type,'Scale fixture']);
    for($start=1;$start<=$rows;$start+=800) {
        $entries=[];$docs=[];$translations=[];
        for($i=$start;$i<=min($rows,$start+799);++$i) {
            $id=cr_id(10000000+$i);
            $entries[]=[$id,$type,$i%7===0?'Straße':'Other','en','draft',0,1,1];
            $docs[]=[$id,'Synthetic body'];
            if($i%11===0) $translations[]=[$id,'de','STRASSE'];
        }
        cms_insert_batches($db,'INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES ',$entries);
        cms_insert_batches($db,'INSERT INTO core_content_documents(subject,body) VALUES ',$docs);
        if($translations) cms_insert_batches($db,'INSERT INTO core_content_translations(subject,locale,title) VALUES ',$translations);
    }
}
function cr_scale_timing(callable $run): array {
    $us=[];
    for($i=0;$i<4;++$i) {
        $start=hrtime(true);$run();$elapsed=max(0,(int)((hrtime(true)-$start)/1000));
        if($i>0) $us[]=$elapsed;
    }
    sort($us,SORT_NUMERIC);
    return ['samples'=>3,'median_us'=>$us[1],'max_us'=>$us[2]];
}
function cr_scale_one(PDO $db,int $rows): array {
    return cms_rollback_snapshot($db,static function(PDO $db) use($rows): array {
        $pg=CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter;
        $at=hrtime(true);cr_scale_seed($db,$rows);
        $seedUs=(int)((hrtime(true)-$at)/1000);
        foreach(['core_content_entries','core_content_documents','core_content_translations'] as $table)
            $db->exec('ANALYZE '.$table);
        $expected=intdiv($rows,7)+intdiv($rows,11)-intdiv($rows,77);
        $ids=[];for($i=1;count($ids)<20;++$i)
            if($i%7===0||$i%11===0) $ids[]=cr_id(10000000+$i);
        $page=static fn()=>cms_content_title_page($db,'STRASSE','e.entry_id,e.title',
            ' FROM core_content_entries e WHERE e.type_key=? AND e.thread_id IS NULL',
            ['fixture-title-scale'],'e.entry_id',1,20);
        $search=cr_scale_timing(static function() use($page,$expected,$ids): void {
            $p=$page();cr_check($p['total']===$expected&&cr_ids($p)===$ids,'scaled Unicode search exact total and first page');
        });
        $tail=cms_content_title_page($db,'STRASSE','e.entry_id,e.title',
            ' FROM core_content_entries e WHERE e.type_key=? AND e.thread_id IS NULL',
            ['fixture-title-scale'],'e.entry_id',PHP_INT_MAX,20);
        $size=($expected-1)%20+1;$last=[];
        for($i=$rows;count($last)<$size;--$i)
            if($i%7===0||$i%11===0) $last[]=cr_id(10000000+$i);
        cr_check($tail['total']===$expected&&$tail['number']===$tail['pages']&&cr_ids($tail)===array_reverse($last),
            'scaled last page and exact order');
        $point=cr_id(10000000+$rows);
        [$where,$args]=cms_content_union_predicate($db,[['type'=>'fixture-title-scale']],false);
        [$from,$bind]=cms_content_predicate_entries_from($where,$args,'de',[$point]);
        $pointSql='SELECT e.entry_id'.$from;
        $pointPlan=cr_query_plan($db,$pointSql,$bind);
        $pointTiming=cr_scale_timing(static function() use($db,$pointSql,$bind,$point): void {
            cr_check(cms_query($db,$pointSql,$bind)->fetchColumn()===$point,'scaled constructor point identity');
        });
        $sampleSql=cms_diag_smoke_queries()['materials'];
        $samplePlan=cr_query_plan($db,$sampleSql,[CMS_DIAG_SMOKE_LIMIT]);
        if($pg) {
            foreach($samplePlan as $node)
                cr_check(!preg_match('/^(?:Parallel )?Seq Scan core_content_(?:entries|documents)(?: |$)/D',$node),
                    'large relation diagnostic cannot use full sequential scan');
        }
        $smokeTiming=cr_scale_timing(static function() use($db): void {
            $r=cms_diag_smoke_sample($db,'materials');
            cr_check($r['state']==='ok'&&$r['sampled']===CMS_DIAG_SMOKE_LIMIT,'bounded material diagnostic on scaled schema');
        });
        require_once __DIR__.'/database-title-index-scale.php';
        $index=cr_title_index_scale_inside($db,$rows,$expected);
        return ['backend'=>$pg?'postgresql':'sqlite','fixture_rows'=>$rows,'matched'=>$expected,'title_index'=>$index,
            'seed_us'=>$seedUs,'search'=>$search,'constructor_point'=>$pointTiming,
            'material_probe'=>$smokeTiming,'point_plan'=>$pointPlan,'probe_plan'=>$samplePlan,
            'php_peak_bytes'=>memory_get_peak_usage(true)];
    });
}
function cr_scale_checks(PDO $db,int $limit): void {
    foreach([10000,100000,1000000] as $rows) {
        if($rows>$limit) break;
        $r=cr_scale_one($db,$rows);
        cr_check(!$db->inTransaction()&&cms_query($db,"SELECT 1 FROM core_content_types WHERE type_key='fixture-title-scale'")->fetchColumn()===false,
            'scaled fixture rolled back');
        echo 'DATABASE_SCALE_FIXTURE='.json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
    }
}
