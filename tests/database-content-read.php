<?php
// SPDX-License-Identifier: MIT
// Same real core read pipeline on both physical engines. Synthetic data only;
// this never opens a live site. All changes remain in the disposable fixture.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/database/postgresql/plan.php';
require_once dirname(__DIR__).'/system/core/content-query.php';
$pg=($argv[1]??'')==='--postgresql';
if(count($argv)!==($pg?2:1)) exit(2);
$n=0;
function cr_check(bool $ok,string $label): void {
    global $n;
    if(!$ok) throw new LogicException('Content read parity: '.$label);
    ++$n;
}
function cr_id(int $i): string {return 'c-'.str_pad(dechex($i),32,'0',STR_PAD_LEFT);}
function cr_ids(array $page): array {return array_column($page['items'],'entry_id');}
$adapter=cms_database_adapter($pg?'postgresql':'sqlite');$created=false;
if($pg) {
    $host=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');$user=getenv('CMS_TEST_PG_USER');
    if(!is_string($host)||!str_starts_with($host,'/')||!is_string($port)||!ctype_digit($port)||!is_string($user))
        throw new LogicException('Disposable PostgreSQL fixture configuration required.');
    $db=$adapter->connect(['host'=>$host,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$user]);
    $plan=CmsPostgresqlSchemaPlan::create([]);$ref=$plan->reference($db);
    cms_transaction($db,static fn(PDO $db)=>$plan->applyFixtureInside($db));$created=true;
    $db->exec('SET search_path TO cms_site,pg_catalog,pg_temp');
} else {
    $db=$adapter->connect(['path'=>':memory:']);cms_db_require_version($db);
    cms_transaction($db,static function(PDO $db): void {cms_core_install_inside($db);});
}
try {
    $now=time();$type='fixture-read';$hidden='fixture-hidden';
    cms_transaction($db,static function(PDO $db) use($type,$hidden,$now): void {
        cms_access_initialize($db);
        cms_query($db,'INSERT INTO core_content_types(type_key,title,comments) VALUES(?,?,1)',[$type,'Public']);
        cms_query($db,'INSERT INTO core_content_types(type_key,title,comments) VALUES(?,?,1)',[$hidden,'Assigned']);
        cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key=?",[$hidden]);
        foreach([[1,$type,'Zulu','published',10],[2,$type,'beta','published',20],
                 [3,$type,'ALPHA','published',30],[4,$type,'Ångström','published',40],
                 [5,$type,'Draft','draft',50],[6,$type,'Future','published',$now+3600],
                 [7,$hidden,'Private','published',70],[8,$type,'Alpha','published',80]] as [$i,$kind,$title,$state,$at]) {
            $id=cr_id($i);
            cms_query($db,'INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,\'en\',?,?,?,?)',
                [$id,$kind,$title,$state,$at,$at,$at]);
            cms_document_write_inside($db,$id,'Body '.$i,true);
        }
        cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','aardvark')",[cr_id(1)]);
        cms_query($db,"INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','')",[cr_id(2)]);
        cms_query($db,"INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES(?,'day','Day','date',1)",[$type]);
        foreach([[1,'2027-01-03'],[2,'2027-01-01'],[3,'2027-01-02']] as [$i,$v])
            cms_query($db,"INSERT INTO core_content_values(type_key,entry_id,field_key,value,order_key) VALUES(?,?,'day',?,?)",[$type,cr_id($i),$v,$v]);
        // Global reply numbers; hidden/pending branches never leak activity.
        foreach([[11,1,'published',100,null],[12,1,'published',110,1],
                 [13,1,'archived',120,null],[14,1,'published',900,3],
                 [15,1,'pending',130,null],[16,1,'published',950,5],
                 [17,2,'published',200,null],[18,3,'published',1,null]] as [$i,$thread,$state,$at,$parent]) {
            $id=cr_id($i);
            cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at,thread_id,reply_no,parent_reply)
                VALUES(?,?,'','en',?,?,?,?,?,?,?)",[$id,$type,$state,0,$at,$at,cr_id($thread),$i-10,$parent]);
            cms_document_write_inside($db,$id,'Reply '.$i,true);
        }
    });
    $config=['type'=>$type,'order'=>'title'];
    $all=cms_content_page($db,$config,1,20,true,null,'de');
    $expected=array_map('cr_id',[1,3,8,2,4]);
    cr_check(cr_ids($all)===$expected&&$all['total']===5,'localized ASCII order, tie and exact authorized total');
    cr_check($all['items'][0]['title_locale']==='de'&&$all['items'][3]['title_locale']==='en','empty translation falls back');
    cr_check(!array_key_exists('body',$all['items'][0]),'list omits body');
    $last=cms_content_page($db,$config,PHP_INT_MAX,2,true,null,'de');
    cr_check(cr_ids($last)===[cr_id(4)]&&$last['number']===3&&$last['pages']===3&&$last['total']===5,'clamped last page');
    $pin=$config+['pin'=>cr_id(4)."\n".cr_id(2)."\n".cr_id(5)."\n".cr_id(4)];
    cr_check(cr_ids(cms_content_page($db,$pin,1,20,true,null,'de'))===array_map('cr_id',[4,2,1,3,8]),'multiple ordered pins never reveal drafts');
    $detail=cms_content_page($db,$config,9,2,true,cr_id(1),'de');
    cr_check($detail['total']===1&&$detail['number']===1&&$detail['items'][0]['body']==='Body 1','one authorized detail');
    foreach([5,6,7,9] as $i) cr_check(cms_content_page($db,['order'=>'title'],1,10,true,cr_id($i),'de')['total']===0,'hidden detail '.$i);
    $neighbors=cms_content_neighbors($db,$config,cr_id(8),'de',null,true);
    cr_check($neighbors['previous_id']===cr_id(3)&&$neighbors['next_id']===cr_id(2)&&(int)$neighbors['ordinal']===3&&(int)$neighbors['total']===5,'same order and count in neighbors');
    $num=['type'=>$type,'order'=>'field_asc','sort_field'=>'day'];
    cr_check(cr_ids(cms_content_page($db,$num,1,20))===array_map('cr_id',[2,3,1,8,4]),'typed order key and NULL last');
    $activity=['type'=>$type,'order'=>'activity'];
    cr_check(cr_ids(cms_content_page($db,$activity,1,20))===array_map('cr_id',[2,1,8,4,3]),'visible reply activity, no hidden branch or older reply activity');
    $reply=cms_content_discussion_page($db,cr_id(1),2,1,true);
    cr_check($reply['total']===2&&$reply['pages']===2&&$reply['number']===2&&count($reply['items'])===1,'visible discussion page');
    cr_check((int)$reply['items'][0]['id']===2&&(int)$reply['items'][0]['parent_position']===1&&$reply['items'][0]['quote_body']==='Reply 11','authorized same-thread parent quote');
    $empty=cms_content_discussion_page($db,cr_id(4),99,3,true);
    cr_check($empty===['items'=>[],'total'=>0,'pages'=>1,'number'=>1],'empty discussion metadata');
    $admin=cms_content_discussion_page($db,cr_id(1),99,2,false);
    cr_check($admin['total']===6&&$admin['pages']===3&&$admin['number']===3&&array_map('intval',array_column($admin['items'],'id'))===[2,1],'administrative pagination');
    foreach([[1,1,1],[2,1,1],[3,1,0],[4,1,0],[6,1,0],[7,1,0],[7,2,1],[99,1,0]] as [$i,$thread,$ok])
        cr_check((int)cms_query($db,cms_content_parent_visible_sql(),[$i,cr_id($thread),cr_id($thread)])->fetchColumn()===$ok,'ancestor visibility '.$i.'/'.$thread);
    // Exact read predicate is reused without a translation join for counts.
    cms_rollback_snapshot($db,static function(PDO $db) use($config,$expected,$type): void {
        [$where,$args]=cms_content_union_predicate($db,[$config,$config]);
        [$count,$bind]=cms_content_predicate_entries_from($where,$args,null,null);
        [$rows,$rowBind]=cms_content_predicate_entries_from($where,$args,'de',null);
        cr_check(!str_contains($count,'core_content_translations')&&str_contains($rows,'core_content_translations')&&$rowBind===['de',...$bind],'count projection omits unrelated translation lookup');
        cr_check((int)cms_query($db,'SELECT count(*)'.$count,$bind)->fetchColumn()===count($expected),'overlapping source count stays unique');
        [$pointFrom,$pointBind]=cms_content_predicate_entries_from($where,$args,'de',[cr_id(1),cr_id(5),cr_id(8)]);
        $pointIds=cms_query($db,'SELECT e.entry_id'.$pointFrom.' ORDER BY e.entry_id',$pointBind)->fetchAll(PDO::FETCH_COLUMN);
        cr_check($pointIds===[cr_id(1),cr_id(8)],'bounded point join preserves authorization on both engines');
        cms_query($db,"UPDATE core_content_access SET visibility='assigned' WHERE type_key=?",[$type]);
        cr_check(cms_content_page($db,$config,1,20,true,null,'de')['total']===0,'revoked access in the same snapshot');
        cms_query($db,"UPDATE core_content_fields SET public=0 WHERE type_key=? AND field_key='day'",[$type]);
        cr_check(cr_ids(cms_content_page($db,['type'=>$type,'order'=>'field_asc','sort_field'=>'day'],1,20,false))!==[],'administrative rows still exist without public field ordering');
    });
    cr_check(cr_ids(cms_content_page($db,$config,1,20,true,null,'de'))===$expected,'rollback restores original visibility and order');
    cr_check(!$db->inTransaction(),'standalone reads do not retain a transaction');
    require_once __DIR__.'/database-query-portability.php';
    cr_query_portability_checks($db);
    require_once __DIR__.'/database-title-index.php';
    cr_title_index_checks($db);
    cr_scale_checks($db,cr_scale_limit());
    require_once __DIR__.'/database-content-mutation.php';
    cr_mutation_checks($db,$type);
    if($pg) cms_transaction($db,static fn(PDO $db)=>$plan->verifyInside($db,$ref));
    else cr_check(cms_sqlite_integrity_checks($db,true)===['integrity'=>true,'foreign_keys'=>true],'native integrity');
    echo 'DATABASE_CONTENT_READ=PASS backend='.($pg?'postgresql':'sqlite').' checks='.$n.PHP_EOL;
} finally {
    if($db->inTransaction()) $db->rollBack();
    if($pg&&$created) $db->exec('SET search_path TO pg_catalog,pg_temp; DROP SCHEMA cms_site CASCADE');
}
