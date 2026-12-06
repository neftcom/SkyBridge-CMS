#!/usr/bin/env python3
"""Isolated SQLite verification of migration 5 (not full application acceptance)."""
import sqlite3,hashlib,pathlib,json
root=pathlib.Path(__file__).resolve().parents[1]
sql=(root/'update/modules/text-library/000005.sql').read_bytes()
manifest=json.loads((root/'modules/text-library/module.json').read_text())
assert hashlib.sha256(sql).hexdigest()==manifest['schema_steps']['5']
c=sqlite3.connect(':memory:');c.execute('PRAGMA foreign_keys=ON')
c.executescript('CREATE TABLE core_accounts(id INTEGER PRIMARY KEY); CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY); CREATE TABLE mod_text_library__sections(id INTEGER PRIMARY KEY);')
c.executescript(sql.decode()); c.executescript('INSERT INTO core_accounts VALUES(1),(2);INSERT INTO core_page_blocks VALUES(1),(2);INSERT INTO mod_text_library__sections VALUES(1);')
q='INSERT INTO mod_text_library__studies(account_id,block_id,block_revision,collection,work_id,origin,locale,question,start_key,provider_stamp,prompt_revision,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT(account_id,start_key) DO NOTHING'
v=(1,1,1,'',0,'https://example.test','ru','Question','a'*32,'b'*64,'c'*64,1,1)
assert c.execute(q,v).rowcount==1 and c.execute(q,v).rowcount==0
assert c.execute(q,(2,*v[1:])).rowcount==1
assert not c.execute('SELECT id FROM mod_text_library__studies WHERE id=? AND account_id=?',(1,2)).fetchall()
assert c.execute('UPDATE mod_text_library__studies SET revision=revision+1,attempt_key=? WHERE id=1 AND revision=1',('d'*32,)).rowcount==1
assert c.execute('UPDATE mod_text_library__studies SET revision=revision+1 WHERE id=1 AND revision=1').rowcount==0
f='INSERT INTO mod_text_library__findings(study_id,section_id,source_token,text_page,quote_start,quote_end,evidence,observation,created_at) VALUES(?,?,?,?,?,?,?,?,?) ON CONFLICT(study_id,section_id,source_token,quote_start,quote_end) DO NOTHING'
a=(1,1,'e'*64,1,0,6,'source','finding',1)
assert c.execute(f,a).rowcount==1 and c.execute(f,a).rowcount==0
try: c.execute(f,(1,1,'e'*64,1,10,9,'source','finding',1)); raise AssertionError('bad anchor accepted')
except sqlite3.IntegrityError: pass
try: c.execute('UPDATE mod_text_library__studies SET last_read_json=? WHERE id=1',('{}',));raise AssertionError('half checkpoint accepted')
except sqlite3.IntegrityError: pass
c.execute('DELETE FROM core_accounts WHERE id=1');assert not c.execute('SELECT * FROM mod_text_library__findings').fetchall()
assert c.execute('SELECT account_id FROM mod_text_library__studies').fetchall()==[(2,)]
c.execute('DELETE FROM core_page_blocks WHERE id=1'); assert not c.execute('SELECT id FROM mod_text_library__studies').fetchall()
assert not c.execute('PRAGMA foreign_key_check').fetchall()
print('PASS: migration 5 hash, DDL, request identity, revision CAS, anchors and cascades (isolated SQLite).')
