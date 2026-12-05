#!/usr/bin/env python3
"""Current placement ACL is optional, isolated and preserves type grants."""
from document_fixture import insert_document
from pathlib import Path
import hashlib,json,sqlite3,runpy
root=Path(__file__).resolve().parents[1]
core=root/'system/core'
base=runpy.run_path(str(root/'tests/content-unified-chain.py'))
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
db=base['fresh'](base['target'])
uid='1'*32
insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'forum','','',1,1,1,0,1,'{}')",(uid,))
db.execute("INSERT INTO core_content_types(type_key,title) VALUES('forum','Forum')")
db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('forum','Forum','catalog')")
db.execute("INSERT INTO core_page_blocks(id,page_uid,module_id,position,config_json) VALUES(1,?,'@content',0,?)",(uid,json.dumps(dict(type='forum',set='forum',view='forum'))))
db.execute("INSERT INTO core_site_sections VALUES(?,1,'forum','forum','forum',NULL,'/forum')",(uid,))
db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'alice','a@example.test','fixture',1,1)")
db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='forum'")
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','forum','account',1,'editor')")
eid='c-'+'a'*32
insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'forum','title','body','en','published',0,1,1)",(eid,))
db.execute("INSERT INTO core_content_members VALUES('forum',?)",(eid,))
ck(db.execute('SELECT count(*) FROM core_placement_access').fetchone()==(0,),'new blocks inherit, no implicit policy copies')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys on clean installation')
db.execute('INSERT INTO core_placement_access(block_id) VALUES(1)')
ck(db.execute('SELECT count(*) FROM core_placement_roles WHERE block_id=1').fetchone()==(6,),'common templates seed local roles')
ck(db.execute("SELECT permissions FROM core_content_roles WHERE type_key='forum' AND role_key='editor'").fetchone()==(39,),'type roles unchanged')
print(f'PASS: {n} local ACL initialization and preservation checks; SQLite {sqlite3.sqlite_version}.')
