#!/usr/bin/env python3
"""Exercise the complete current library DDL with minimal core identity fixtures."""
import json
import sqlite3
from pathlib import Path

root = Path(__file__).resolve().parents[1]
module = root / 'modules/text-library'
manifest = json.loads((module / 'module.json').read_text())
assert manifest['schema_base'] == manifest['schema_version'] == 6
assert not manifest.get('schema_steps')
assert not (module / 'schema-current.sql').exists()
assert not (module / 'migrations').exists()
assert not (root / 'update/modules/text-library').exists()
assert not (root / 'install/update/modules/text-library').exists()

c = sqlite3.connect(':memory:')
c.execute('PRAGMA foreign_keys=ON')
c.executescript('CREATE TABLE core_accounts(id INTEGER PRIMARY KEY); CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY); CREATE TABLE core_content_entries(entry_id TEXT PRIMARY KEY);')
c.executescript((module / 'schema.sql').read_text())
prefix = 'mod_text_library__'
tables = {r[0][len(prefix):] for r in c.execute("SELECT name FROM sqlite_schema WHERE type='table' AND name GLOB 'mod_text_library__*'")}
assert tables == {'works','editions','sections','alignments','search_postings','search_ready','notes','ai_grants','ai_requests','studies','findings'}
c.executescript('''
INSERT INTO core_accounts VALUES(1),(2);
INSERT INTO core_page_blocks VALUES(1),(2);
INSERT INTO core_content_entries VALUES('work'),('source');
INSERT INTO mod_text_library__works(id,entry_id,entry_revision,kind,collection) VALUES(1,'work',1,'manuscript','library');
INSERT INTO mod_text_library__editions(id,work_id,title,language,kind,bibliography) VALUES(1,1,'Original','ru','original','Source A'),(2,1,'Copy','en','witness','Source B');
INSERT INTO mod_text_library__sections(id,edition_id,position,reference,label,entry_id,entry_revision) VALUES(1,1,1,'1r','Leaf 1','source',1),(2,2,1,'1r','Leaf 1',NULL,NULL);
INSERT INTO mod_text_library__sections(id,edition_id,parent_id,position,reference,label) VALUES(3,1,1,1,'1r.a','Section');
INSERT INTO mod_text_library__alignments VALUES(1,2,'uncertain',1,1);
''')

def reject(sql, args=()):
    try:
        c.execute(sql, args)
    except sqlite3.IntegrityError:
        return
    raise AssertionError('Expected constraint rejection: ' + sql)

reject("INSERT INTO mod_text_library__sections(edition_id,parent_id,position,reference,label) VALUES(2,1,2,'2','Invalid')")
reject("INSERT INTO mod_text_library__sections(edition_id,position,reference,label) VALUES(1,1,'2','Duplicate position')")
reject("UPDATE mod_text_library__editions SET state='published' WHERE id=1")
c.execute("UPDATE mod_text_library__editions SET state='published', reviewed_at=1, license='CC0', attribution='Owner', evidence='reviewed' WHERE id=1")
assert c.execute('SELECT count(*) FROM mod_text_library__ai_grants').fetchone()[0] == 0
c.execute('INSERT INTO mod_text_library__ai_grants VALUES(1,1,?,1)', ('a'*32,))
reject('INSERT INTO mod_text_library__ai_grants VALUES(2,1,?,1)', ('invalid',))
c.execute('DELETE FROM mod_text_library__ai_grants WHERE edition_id=1')
assert c.execute('SELECT count(*) FROM mod_text_library__ai_grants').fetchone()[0] == 0
c.executescript("INSERT INTO mod_text_library__search_postings VALUES('abc',1),('bcd',1),('abc',2); INSERT INTO mod_text_library__search_ready VALUES(1);")
assert c.execute("SELECT section_id FROM mod_text_library__search_postings WHERE gram IN ('abc','bcd') GROUP BY section_id HAVING count(*)=2").fetchall() == [(1,)]
reject("INSERT INTO mod_text_library__search_postings VALUES('abc',1)")
c.execute('DELETE FROM mod_text_library__search_postings WHERE section_id=1')
assert c.execute('SELECT section_id FROM mod_text_library__search_postings').fetchall() == [(2,)]
notes = 'INSERT INTO mod_text_library__notes(account_id,section_id,section_revision,edition_revision,entry_revision,body,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)'
v = (1,1,1,1,1,'note',1,1)
c.execute(notes,v); reject(notes,v); c.execute(notes,(2,*v[1:]))
assert c.execute('SELECT body FROM mod_text_library__notes WHERE account_id=1 AND section_id=1').fetchall() == [('note',)]
assert c.execute('UPDATE mod_text_library__notes SET revision=revision+1 WHERE account_id=1 AND revision=1').rowcount == 1
assert c.execute('UPDATE mod_text_library__notes SET revision=revision+1 WHERE account_id=1 AND revision=1').rowcount == 0
requests = 'INSERT INTO mod_text_library__ai_requests(account_id,block_id,section_id,request_key,context_sha256,selection_json,text_page,comparison_page,question,created_at) VALUES(?,?,?,?,?,?,?,?,?,?) ON CONFLICT(account_id,request_key) DO NOTHING'
v = (1,1,1,'a'*32,'b'*64,'[1]',1,1,'Question',1)
assert c.execute(requests,v).rowcount == 1 and c.execute(requests,v).rowcount == 0
assert not c.execute('SELECT id FROM mod_text_library__ai_requests WHERE id=1 AND account_id=2').fetchall()
assert c.execute(requests,(2,*v[1:])).rowcount == 1
studies = 'INSERT INTO mod_text_library__studies(account_id,block_id,block_revision,collection,work_id,origin,locale,question,start_key,provider_stamp,prompt_revision,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT(account_id,start_key) DO NOTHING'
v = (1,1,1,'library',0,'https://example.test','ru','Question','a'*32,'b'*64,'c'*64,1,1)
assert c.execute(studies,v).rowcount == 1 and c.execute(studies,v).rowcount == 0
assert c.execute(studies,(2,*v[1:])).rowcount == 1
assert not c.execute('SELECT id FROM mod_text_library__studies WHERE id=1 AND account_id=2').fetchall()
assert c.execute('UPDATE mod_text_library__studies SET revision=revision+1,attempt_key=? WHERE id=1 AND revision=1',('d'*32,)).rowcount == 1
assert c.execute('UPDATE mod_text_library__studies SET revision=revision+1 WHERE id=1 AND revision=1').rowcount == 0
reject('UPDATE mod_text_library__studies SET last_read_json=? WHERE id=1',('{}',))
findings = 'INSERT INTO mod_text_library__findings(study_id,section_id,source_token,text_page,quote_start,quote_end,evidence,observation,created_at) VALUES(?,?,?,?,?,?,?,?,?) ON CONFLICT(study_id,section_id,source_token,quote_start,quote_end) DO NOTHING'
v = (1,1,'e'*64,1,0,6,'source','finding',1)
assert c.execute(findings,v).rowcount == 1 and c.execute(findings,v).rowcount == 0
reject(findings,(1,1,'e'*64,1,10,9,'source','finding',1))
c.execute('DELETE FROM core_accounts WHERE id=1')
assert not c.execute('SELECT * FROM mod_text_library__findings').fetchall()
for table in ('notes','ai_requests','studies'):
    assert c.execute('SELECT account_id FROM mod_text_library__'+table).fetchall() == [(2,)]
c.execute('DELETE FROM core_page_blocks WHERE id=1')
for table in ('ai_requests','studies'):
    assert not c.execute('SELECT * FROM mod_text_library__'+table).fetchall()
c.execute("DELETE FROM core_content_entries WHERE entry_id='source'")
assert c.execute('SELECT entry_id,entry_revision FROM mod_text_library__sections WHERE id=1').fetchone() == (None,1)
assert not c.execute('PRAGMA foreign_key_check').fetchall()
assert c.execute('PRAGMA integrity_check').fetchone() == ('ok',)
print('PASS: complete schema 6 baseline, relationships, search postings, notes, AI rights, private identities, revisions, anchors and cascades (isolated SQLite).')
