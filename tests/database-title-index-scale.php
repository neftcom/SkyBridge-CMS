<?php
// SPDX-License-Identifier: MIT
// Companion of the existing rollback-only native scale fixture. No live DB,
// automatic install admission or claimed production throughput.
require_once dirname(__DIR__).'/system/database/title-index-candidate.php';

function cr_title_index_scale_inside(PDO $db,int $rows,int $expected): array {
    $type='fixture-title-scale';$first=10000001;$last=10000000+$rows;
    $full=$rows===10000||(getenv('CMS_TEST_DB_TITLE_INDEX_FULL')==='1'&&$rows===cr_scale_limit());
    $prefix=$full?$rows:min($rows,2048);$suffix=$full?0:min($rows-$prefix,2048);
    // One rare hit in each of the indexed and, in mixed mode, unindexed
    // regions. Preserve the existing common title/translation workload.
    $middle=10000000+intdiv($rows,2);
    $needle='Zq7 rarity fixture';
    foreach([$middle,$last] as $at)
        cr_check(cms_query($db,'UPDATE core_content_entries SET title=title||? WHERE entry_id=?',[' '.$needle,cr_id($at)])->rowCount()===1,'scale rare title source');
    $index=CmsTitleIndexCandidate::openFixtureInside($db);
    $indexed=0;$buildStart=hrtime(true);
    $ranges=[[$first,$first+$prefix-1]];
    if($suffix>0) $ranges[]=[$last-$suffix+1,$last];
    foreach($ranges as [$lo,$hi]) for($start=$lo;$start<=$hi;$start+=128) {
        $ids=[];for($i=$start;$i<=min($hi,$start+127);++$i) $ids[]=cr_id($i);
        $r=$index->refreshInside($ids);
        cr_check($r===['indexed'=>count($ids),'fallback'=>0],'scaled bounded projection publication');
        $indexed+=$r['indexed'];
    }
    $buildUs=(int)((hrtime(true)-$buildStart)/1000);
    cr_check($indexed===$prefix+$suffix&&($full?$indexed===$rows:$indexed<$rows),'explicit scale projection coverage');
    cr_check((int)$db->query('SELECT count(*) FROM core_title_index_state')->fetchColumn()===$indexed,'scaled physical projection state count');
    cr_check($index->verifyInside(cr_id($first))&&$index->verifyInside(cr_id($last)),'scaled first and last exact posting sets');
    cr_check($index->verifyInside(cr_id($middle))===$full,'mixed projection readiness matches explicit coverage');
    foreach(['core_title_index_state','core_title_index_postings'] as $table) $db->exec('ANALYZE '.$table);
    $select='e.entry_id,e.title';$from=' FROM core_content_entries e WHERE e.type_key=? AND e.thread_id IS NULL';
    $page=static fn(string $q,int $number=1)=>$index->page($q,$select,$from,[$type],'e.entry_id',$number,20);
    $exact=static fn(string $q,int $number=1)=>cms_content_title_page($db,$q,$select,$from,[$type],'e.entry_id',$number,20);
    // Equality is a hard gate. Timing is evidence, not a brittle speed claim.
    $common=$exact('STRASSE');
    cr_check($common['total']===$expected&&$page('STRASSE')===$common&&$page('STRASSE',PHP_INT_MAX)===$exact('STRASSE',PHP_INT_MAX),'scaled indexed common first/last page parity');
    $rare=$exact($needle);
    cr_check($rare['total']===2&&cr_ids($rare)===[cr_id($middle),cr_id($last)]&&$page($needle)===$rare,'rare indexed and fallback title parity');
    $indexCommon=cr_scale_timing(static function()use($page,$common): void {
        cr_check($page('STRASSE')===$common,'timed scaled indexed common exact page');
    });
    $indexRare=cr_scale_timing(static function()use($page,$needle,$rare): void {
        cr_check($page($needle)===$rare,'timed scaled indexed rare exact page');
    });
    $exactRare=cr_scale_timing(static function()use($exact,$needle,$rare): void {
        cr_check($exact($needle)===$rare,'timed scaled reference rare exact page');
    });
    [$where,$args]=$index->filter($needle);
    $plan=cr_query_plan($db,'SELECT '.$select.$from.$where.' ORDER BY e.entry_id',[$type,...$args]);
    // Source updates invalidate a ready entry. Exact fallback must still
    // find it before the selective publication and after the new publication.
    $id=cr_id($last);$changed='Zq7 changed fixture';
    cms_query($db,'UPDATE core_content_entries SET title=title||? WHERE entry_id=?',[' '.$changed,$id]);
    cr_check(!$index->verifyInside($id)&&$page($changed)===$exact($changed)&&cr_ids($page($changed))===[$id],'scaled mutation exact fallback');
    $index->refreshInside([$id]);
    cr_check($index->verifyInside($id)&&$page($changed)===$exact($changed),'scaled mutation exact reconstruction');
    return ['coverage'=>$full?'full':'mixed','source_rows'=>$rows,'indexed_rows'=>$indexed,
        'unindexed_rows'=>$rows-$indexed,'build_us'=>$buildUs,'indexed_common'=>$indexCommon,
        'indexed_rare'=>$indexRare,'exact_rare'=>$exactRare,'rare_plan'=>$plan,
        'php_peak_bytes'=>memory_get_peak_usage(true)];
}
