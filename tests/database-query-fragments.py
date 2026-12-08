#!/usr/bin/env python3
"""Execute actual PHP-generated portable fragments on independent SQLite."""
import json
from pathlib import Path
import sqlite3
import subprocess

root = Path(__file__).resolve().parents[1]
code = r'''
require 'system/database/adapter.php';
$out=[];
foreach(['sqlite','postgresql'] as $engine) {
    $db=cms_database_adapter($engine);
    $out[$engine]=[
        'key'=>$db->hexKeySql('record_key',32,'.dat'),
        'state'=>$db->jsonTextSql('payload',['targets','mail','state'],true),
        'target'=>$db->jsonTextSql('payload',['targets','mail','to'],true),
        'result'=>$db->jsonTextSql('payload','state',true),
        'object'=>$db->jsonObjectSql('payload','module_output')
    ];
    foreach([fn()=>$db->hexKeySql('record_key',32,".x'"),fn()=>$db->hexKeySql('record_key',0,'.dat'),
        fn()=>$db->jsonTextSql('payload',['targets','x.y']),fn()=>$db->jsonTextSql('payload',[]),
        fn()=>$db->jsonTextSql('payload',['targets',1]),
        fn()=>$db->jsonObjectSql('payload',"x'"),fn()=>$db->jsonObjectSql('payload OR 1=1','state')] as $bad) {
        try {$bad();throw new LogicException('Invalid fragment accepted.');} catch(InvalidArgumentException $e) {}
    }
}
echo json_encode($out,JSON_THROW_ON_ERROR);
'''
fragments = json.loads(subprocess.check_output(['php','-r',code],cwd=root,text=True))
sql = fragments['sqlite']
pg = fragments['postgresql']
assert "cms_site.core_json_text(payload,'targets','mail','state')" in pg['state']
assert 'NOT GLOB' not in pg['key'] and 'octet_length(record_key)=36' in pg['key']
db=sqlite3.connect(':memory:')
db.execute('CREATE TABLE fixture(id INTEGER PRIMARY KEY,record_key TEXT,format TEXT,payload TEXT)')
key='ab'*16+'.dat'
ready='{"targets":{"mail":{"state":"ready","to":"x@example.test"}}}'
rows=[(key,'json',ready),('ab'*16+'.DAT','json',ready),('AB'*16+'.dat','json',ready),
      ('ab'*15+'aя.dat','json',ready),('ab'*16+'.dat\x00','json',ready),
      (key,'json','{broken'),(key,'json','{"targets":{"mail":{"state":"ready","to":123}}}'),
      (key,'text',ready),(key,'json','{"targets":{"mail":{"state":"failed","to":"x@example.test"}}}'),
      (key,'json','{"targets":{"mail":{"state":"ready","state":"failed","to":"x@example.test"}}}'),
      (key,'json','{"state":"accepted"}'),(key,'json','{"state":"rejected"}'),
      (key,'json','{"state":true}'),(key,'json','{"state":"quota"}')]
db.executemany('INSERT INTO fixture(record_key,format,payload) VALUES(?,?,?)',rows)
assert [r[0] for r in db.execute(f'SELECT id FROM fixture WHERE {sql["key"]} ORDER BY id')]==[1,*range(6,15)]
assert [r[0] for r in db.execute(f"SELECT id FROM fixture WHERE {sql['key']} AND format='json' AND {sql['state']}='ready' AND {sql['target']}=? ORDER BY id",('x@example.test',))]==[1,10]
assert db.execute(f"SELECT count(CASE WHEN {sql['result']}='accepted' THEN 1 END),count(CASE WHEN {sql['result']} IN ('rejected','authorization','quota') THEN 1 END) FROM fixture").fetchone()==(1,2)
assert db.execute('SELECT octet_length(?)',('Карта',)).fetchone()==(10,)
assert "cms_site.core_json_path(payload,'module_output')" in pg['object']
for raw, expected in [(None, {}), ('{}', {}), ('{"module_output":{}}', {}),
                      ('{"module_output":{"output:content-blocks:body":"0"}}', {'output:content-blocks:body':'0'}),
                      ('{"module_output":null}', None), ('{"module_output":[]}', None),
                      ('{"module_output":"{}"}', None), ('[]', None), ('{broken', None)]:
    value = db.execute(f'SELECT {sql["object"]} FROM (SELECT ? AS payload)', (raw,)).fetchone()[0]
    assert (None if value is None else json.loads(value)) == expected, (raw, value)
print('DATABASE_QUERY_FRAGMENTS=PASS (PHP fragments; SQLite execution; PostgreSQL generation only)')
