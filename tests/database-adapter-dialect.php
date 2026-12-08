<?php
// Internal fixture companion; loaded by database-adapter.php.
// Run actual common expressions and selected module SQL against the same
// disposable schema on both native engines. These are operation fixtures,
// not module schema installation or live external delivery qualification.
function ck_text_dialect(PDO $db,bool $pg=false): void {
    require_once dirname(__DIR__).'/modules/ai-chat/search.php';
    require_once dirname(__DIR__).'/modules/sitemap/state.php';
    if($pg) $db->exec('CREATE SCHEMA cms_dialect_fixture; SET search_path TO cms_dialect_fixture,pg_catalog,pg_temp');
    try {
        ck(CmsDatabaseConnections::adapter($db)===cms_database_adapter($pg?'postgresql':'sqlite'),'native connection retains its own dialect');
        $db->exec('CREATE TABLE text_fixture(id bigint PRIMARY KEY,title text NOT NULL,document text);
            CREATE TABLE core_accounts(id bigint PRIMARY KEY,login text NOT NULL);
            CREATE TABLE mod_ai_chat__messages(id bigint PRIMARY KEY,chat_id text,domain text,sender_id bigint,kind text,body text,locale text,created_at bigint);
            CREATE TABLE mod_sitemap__attempts(attempt_id text PRIMARY KEY,state text,created_at bigint,completed_at bigint,result_json text)');
        $rows=[
            [1,'Zulu','{"state":"accepted","untouched": [1,2]}','accepted'],
            [2,'alpha','{"state":"01"}','01'],
            [3,'Alpha','{"state":"1"}','1'],
            [4,'Äbc','{"state":"first","state":"last"}','first'],
            [5,'äbc','{"state":42}',null],
            [6,'Beta','{"state":null}',null],
            [7,'zulu','{"other":"accepted"}',null],
            [8,'beta','{"state":["accepted"]}',null],
            [9,'gamma','{"state":{"state":"accepted"}}',null],
            [10,'Gamma','["accepted"]',null],
            [11,'delta',null,null],
            [12,'Delta','{"state":"Привет café %_"}','Привет café %_']
        ];
        $expr=cms_database_json_text_sql($db,'t.document','state');
        foreach($rows as [$id,$title,$raw,$expected]) {
            cms_query($db,'INSERT INTO text_fixture VALUES(?,?,?)',[$id,$title,$raw]);
            $result=cms_query($db,"SELECT $expr AS extracted,document FROM text_fixture t WHERE id=?",[$id])->fetch();
            ck($result['extracted']===$expected&&$result['document']===$raw,'typed JSON member and preserved bytes '.$id);
        }
        ck(array_map('intval',cms_query($db,"SELECT id FROM text_fixture t WHERE $expr=?",['accepted'])->fetchAll(PDO::FETCH_COLUMN))===[1],'strict JSON string filter');
        ck(array_map('intval',cms_query($db,"SELECT id FROM text_fixture t WHERE $expr=?",['01'])->fetchAll(PDO::FETCH_COLUMN))===[2],'text identity not numeric');
        $order=cms_database_ascii_order_sql($db,'t.title');
        ck(array_map('intval',$db->query("SELECT id FROM text_fixture t ORDER BY $order,id")->fetchAll(PDO::FETCH_COLUMN))===[2,3,6,8,11,12,9,10,1,7,4,5],'ASCII NOCASE stable tie ordering');
        denied(fn()=>cms_database_contains_sql($db,'title OR 1=1'));
        denied(fn()=>cms_database_json_text_sql($db,'document',"x'"));
        denied(fn()=>cms_database_ascii_order_sql($db,'title DESC'));
        $db->exec("INSERT INTO core_accounts VALUES(1,'alice')");
        foreach([[1,'a','member','Привет hidden'],[2,'a','member','Привет %_'],[3,'b','member','Привет other'],[4,'a','guest','Привет guest'],[5,'a','member','привет'],[6,'a','member',"x' OR 1=1 --"]] as [$id,$chat,$domain,$body])
            cms_query($db,"INSERT INTO mod_ai_chat__messages VALUES(?,?,?,1,'user',?,'en',1)",[$id,$chat,$domain,$body]);
        $sql=cms_chat_search_sql($db);
        foreach([['Привет',2],['%_',2],['привет',5],["x' OR 1=1 --",6]] as [$term,$id]) {
            $args=['a',1,$term];
            $total=(int)cms_query($db,$sql['count'],$args)->fetchColumn();
            $hits=cms_query($db,$sql['items'],[...$args,10,0])->fetchAll();
            ck($total===1&&count($hits)===1&&(int)$hits[0]['id']===$id&&$hits[0]['author']==='alice','real chat query literal and private cutoff');
        }
        ck((int)cms_query($db,$sql['count'],['a',1,'absent'])->fetchColumn()===0,'no search match');
        cms_query($db,"INSERT INTO mod_sitemap__attempts VALUES(?,'queued',100,NULL,NULL)",['attempt']);
        $finish=static fn(PDO $db)=>mod_sitemap__complete_inside($db,'attempt',mod_sitemap__result('accepted',200),80);
        cms_rollback_snapshot($db,$finish);
        ck($db->query("SELECT state FROM mod_sitemap__attempts")->fetchColumn()==='queued','module write rolls back');
        cms_transaction($db,$finish);
        $state=cms_database_json_text_sql($db,'result_json','state');
        $row=$db->query("SELECT state,completed_at,$state AS result_state FROM mod_sitemap__attempts")->fetch();
        ck($row['state']==='done'&&(int)$row['completed_at']===100&&$row['result_state']==='accepted','real module completion and monotonic clock');
        denied(fn()=>cms_transaction($db,$finish));
        if($pg) {
            try {
                cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_one($db,['id'=>'sitemap'],false));
                throw new LogicException('Unqualified module installation accepted.');
            } catch(DomainException $e) {ck($e->getMessage()==='Module schema backend is not qualified.','unqualified module DDL rejected');}
        }
    } finally {
        if($db->inTransaction()) $db->rollBack();
        if($pg) $db->exec('SET search_path TO pg_catalog,pg_temp; DROP SCHEMA cms_dialect_fixture CASCADE');
    }
}
