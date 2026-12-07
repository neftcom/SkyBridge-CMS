<?php
// SPDX-License-Identifier: MIT
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/db.php';
$db=cms_db_connect(':memory:');
$db->exec('CREATE TABLE fixture(id INTEGER PRIMARY KEY,config TEXT NOT NULL)');
$items=['{broken','{}','{"type":null}','{"type":123}','{"type":true}',
    '{"type":"article"}','{"type":"first","type":"second"}','["article"]'];
foreach($items as $i=>$json) cms_query($db,'INSERT INTO fixture VALUES(?,?)',[$i,$json]);
$expr=cms_database_json_text_sql($db,'fixture.config','type',true);
$rows=cms_query($db,'SELECT '.$expr.' AS value FROM fixture ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
if($rows!==[null,null,null,null,null,'article','first',null])
    throw new LogicException('Guarded JSON text projection changed.');
$plain=cms_database_json_text_sql($db,'fixture.config','type');
if(cms_query($db,'SELECT '.$plain.' FROM fixture WHERE id=5')->fetchColumn()!=='article')
    throw new LogicException('Default adapter projection changed.');
echo "DATABASE_JSON_GUARD=PASS\n";
