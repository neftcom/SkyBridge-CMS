#!/usr/bin/env python3
"""Exercise the U2.2 inventory against the current SQL and PHP classifier."""
from document_fixture import insert_document
import hashlib
import json
from pathlib import Path
import runpy
import sqlite3
import tempfile

root = Path(__file__).resolve().parents[1]
tool = runpy.run_path(str(root / 'docs/tools/u2-placement-audit.py'))
q = tool['relation']()
with tempfile.TemporaryDirectory() as tmp:
    path = Path(tmp) / 'copy.sqlite3'
    db = sqlite3.connect(path)
    db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
    for name in ('schema.sql', 'access-schema.sql', 'content-schema.sql', 'content-language.sql',
                 'site-sections.sql', 'content-pages.sql', 'content-access.sql'):
        db.executescript((root / ('system/core/' + name)).read_text())
    db.execute(f"PRAGMA user_version={tool['SCHEMA']}")
    a, b = '1'*32, '2'*32
    for uid, slug in ((a, 'forum'), (b, 'ordinary')):
        insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,1,1,1,0,0,'{}')", (uid, slug, slug, slug))
    for key in ('main', 'second'):
        db.execute('INSERT INTO core_content_types(type_key,title) VALUES(?,?)', (key, key))
        db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,'catalog')", (key, key))
    for position, (uid, key) in enumerate(((a, 'main'), (a, 'second'), (b, 'main'), (b, ''))):
        db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',?,?)", (uid, position, json.dumps({'type':key,'set':key,'view':'forum'})))
    db.execute("INSERT INTO core_site_sections VALUES(?,1,'forum','main','main',NULL,'/forum')", (a,))
    db.execute('INSERT INTO core_site_instances(block_id,page_uid) VALUES(2,?)',(a,))
    db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'fixture','fixture@example.test','hash',1,1)")
    db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','second','account',1,'editor')")
    db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='second'")
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'main','Title','Body','en','published',0,1,1)", ('c-'+'3'*32,))
    db.execute("INSERT INTO core_content_members VALUES('main',?)", ('c-'+'3'*32,))
    db.commit()
    before = hashlib.sha256(path.read_bytes()).hexdigest()
    baseline = tool['read_copy'](path)
    assert baseline['status'] == 'BASELINE_OK'
    assert baseline['placements'] == {'primary':1, 'secondary':1, 'other_content_blocks':2}
    assert baseline['page_sources'] == {'total':2,'material_bound':0,'managed':1,'ordinary_unbound':1,'module_pages':0,'ambiguous':0}
    assert baseline['receipts']['page_context']['core_content_translations']['rows'] == 0
    assert baseline['receipts']['acl']['core_scoped_role_assignments']['rows'] == 1
    assert baseline['receipts']['material']['core_content_members']['rows'] == 1
    assert hashlib.sha256(path.read_bytes()).hexdigest() == before
    # A material-bound page, a module-owned address and an ordinary page are
    # distinct. The trigger refuses dual page and section ownership.
    c, d = '4'*32, '5'*32
    empty = json.dumps({'source_html':'','page_view':'simple','layout':[],'page_blocks':[],'summary':''})
    insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'typed','','',1,1,1,2,0,?)",(c,empty))
    db.execute("INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)",(c,'c-'+'3'*32))
    insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json,module) VALUES(?,'extension','','',1,1,0,3,0,'{}','example')",(d,))
    db.commit()
    assert tool['read_copy'](path)['page_sources'] == {'total':4,'material_bound':1,'managed':1,'ordinary_unbound':1,'module_pages':1,'ambiguous':0}
    baseline=tool['read_copy'](path)
    db.execute("UPDATE core_scoped_role_assignments SET role_key='blocked' WHERE scope_kind='type' AND principal_kind='account' AND type_key='second'")
    db.commit()
    changed = tool['read_copy'](path)
    assert baseline['receipts']['material'] == changed['receipts']['material']
    assert baseline['receipts']['placement'] == changed['receipts']['placement']
    assert baseline['receipts']['acl'] != changed['receipts']['acl']
    # Receipts track the unified physical document and role catalogs and
    # separate material, ordinary-page and placement ownership.
    assert changed['receipts']['material']['core_content_documents']['rows'] == 1
    assert changed['receipts']['page_context']['core_content_documents']['rows'] == 3
    assert changed['receipts']['acl']['core_scoped_roles']['rows'] > 0
    db.execute("UPDATE core_content_documents SET body='Edited body' WHERE subject=?", ('c-'+'3'*32,))
    db.commit()
    edited = tool['read_copy'](path)
    assert edited['receipts']['material'] != changed['receipts']['material']
    for group in ('placement','page_context','acl','placement_acl'):
        assert edited['receipts'][group] == changed['receipts'][group], group
    db.execute("UPDATE core_content_documents SET body=? WHERE subject=?", (json.dumps({'source_html':'Edited page'}), b))
    db.commit()
    page_edited = tool['read_copy'](path)
    assert page_edited['receipts']['page_context'] != edited['receipts']['page_context']
    for group in ('material','placement','acl','placement_acl'):
        assert page_edited['receipts'][group] == edited['receipts'][group], group
    db.execute("UPDATE core_scoped_roles SET title='Edited type role' WHERE scope_kind='type' AND scope_key='second' AND role_key='editor'")
    db.commit()
    role_edited = tool['read_copy'](path)
    assert role_edited['receipts']['acl'] != page_edited['receipts']['acl']
    assert role_edited['receipts']['placement_acl'] == page_edited['receipts']['placement_acl']
    db.execute("UPDATE core_page_blocks SET config_json=? WHERE id=3", (json.dumps({'type':'missing','set':'main'}),))
    db.commit()
    blocked = tool['read_copy'](path)
    assert blocked['status'] == 'BLOCKED' and blocked['blockers']['unresolved_block_type'] == 1
    db.execute(f"PRAGMA user_version={tool['SCHEMA']-1}")
    try:
        tool['audit'](db, q)
    except ValueError:
        pass
    else:
        raise AssertionError('Unknown schema accepted')
    db.close()
print('PASS: U2.2 read-only baseline, U2.1 classification, preservation receipts, ACL changes, orphan and schema gates')
