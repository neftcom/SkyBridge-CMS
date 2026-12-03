#!/usr/bin/env python3
"""Check the direct core schema and its current relationships."""
import re
import hashlib
import sqlite3
import json, subprocess
from pathlib import Path

core = Path(__file__).resolve().parents[1] / 'system/core'
base = ['schema.sql','module-store.sql','access-schema.sql','content-schema.sql','content-language.sql',
        'site-sections.sql','content-pages.sql','content-access.sql','content-delivery.sql','content-import.sql','branding.sql']
target = int(re.search(r'const CMS_DB_SCHEMA=(\d+);',(core/'db.php').read_text())[1])
base_version = int(re.search(r'const CMS_DB_BASE=(\d+);',(core/'db-migrations.php').read_text())[1])
n=0

def check(ok,label):
    global n
    assert ok,label
    n+=1

def fresh(end):
    assert base_version<=end<=target
    db=sqlite3.connect(':memory:',isolation_level=None)
    db.executescript('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;')
    for file in base: db.executescript((core/file).read_text())
    db.execute(f'PRAGMA user_version={base_version}')
    for version in range(base_version+1,end+1):
        raw=(core.parent.parent/'install/update/core'/f'{version:06d}.sql').read_bytes()
        db.executescript(raw.decode('utf-8'))
        db.execute('INSERT INTO core_schema_migrations VALUES(?,?,1,NULL)',(version,hashlib.sha256(raw).hexdigest()))
        db.execute(f'PRAGMA user_version={version}')
    return db

def rejected(db,sql,args=()):
    try: db.execute(sql,args)
    except sqlite3.IntegrityError:
        check(True,'invalid relationship or constraint rejected')
        return
    raise AssertionError(sql)

if __name__ == '__main__':
    db=fresh(target)
    root='c-'+'a'*32; page='b'*32
    for kind in ('forum','blog'):
        db.execute('INSERT INTO core_content_types(type_key,title,comments) VALUES(?,?,1)',(kind,kind))
        db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable) VALUES(?,'location','Location','text',1,1)",(kind,))
    db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'fixture','fixture@example.test','fixture',1,1)")
    db.execute('INSERT INTO core_account_individual VALUES(1)')
    db.execute("INSERT INTO core_account_individual_scopes VALUES(1,'forum',35)")
    db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('board','Board','catalog')")
    db.execute("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,author_id) VALUES(?,'forum','Thread','Text','en','published',1,1,1,1)",(root,))
    db.execute("INSERT INTO core_content_members VALUES('board',?)",(root,))
    db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('forum',?,'location','Amsterdam')",(root,))
    db.execute("INSERT INTO core_content_translations(entry_id,locale,title) VALUES(?,'de','Titel')",(root,))
    db.execute("INSERT INTO core_content_value_translations VALUES('forum',?,'location','de','Amsterdam DE')",(root,))
    db.execute("INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'thread','Thread','Thread',1,1,1,0,1,'{}')",(page,))
    db.execute("INSERT INTO core_page_blocks(id,page_uid,module_id,position,config_json,enabled) VALUES(1,?,'@content',0,'{\"type\":\"forum\",\"set\":\"board\"}',1)",(page,))
    db.execute("INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES('https://forum.example.test','en',NULL)")
    db.execute("INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,host_origin,route_path) VALUES(?,1,'forum','forum','board','https://forum.example.test','/community/forum')",(page,))
    check(db.execute('SELECT route_path FROM core_site_sections').fetchone()==('/community/forum',),'nested route retained')
    check(db.execute('SELECT permissions FROM core_account_individual_scopes').fetchone()==(35,),'individual permissions retained')
    check(db.execute('SELECT count(*) FROM core_schema_migrations').fetchone()==(target-base_version,),'only deployed forward migration receipts')
    profiles=fresh(target)
    profiles.execute("INSERT INTO core_content_types(type_key,title) VALUES('mask-0','Mask')")
    for bad in (-1,27,1.5,'bad'):
        rejected(profiles,"UPDATE core_content_types SET author_profile=? WHERE type_key='mask-0'",(bad,))
    profiles.execute("INSERT INTO core_content_types(type_key,title) VALUES('new-type','New')")
    check(profiles.execute("SELECT author_profile FROM core_content_types WHERE type_key='new-type'").fetchone()==(23,),'fresh default retains original required fields')
    check(profiles.execute('PRAGMA integrity_check').fetchall()==[('ok',)],'author policy upgrade integrity')
    authors=fresh(target)
    authors.execute("INSERT INTO core_content_types(type_key,title) VALUES('forum','Forum')")
    for key,kind in [('text','text'),('media','file'),('related','references')]:
        authors.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES('forum',?,?,?,1)",(key,key,kind))
    authors.execute("UPDATE core_content_fields SET author_input=1,reply_input=2 WHERE field_key='text'")
    rootid='c-'+'1'*32;other='c-'+'2'*32;replyid='c-'+'3'*32
    for item in (rootid,other):
        authors.execute("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'forum','Topic','','en','published',1,1,1)",(item,))
    authors.execute("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'forum','','Reply','en','published',0,1,1,?,1)",(replyid,rootid))
    authors.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('forum',?,'text','Value')",(replyid,))
    authors.execute("INSERT INTO core_content_links VALUES('forum',?,'related',?,0)",(rootid,other))
    authors.execute("UPDATE core_content_fields SET author_input=1,reply_input=2 WHERE field_key IN ('media','related')")
    for key in ('media','related'):
        rejected(authors,'UPDATE core_content_fields SET public=0 WHERE field_key=?',(key,))
        rejected(authors,'UPDATE core_content_fields SET searchable=1 WHERE field_key=?',(key,))
        rejected(authors,'UPDATE core_content_fields SET reply_input=3 WHERE field_key=?',(key,))
    authors.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('forum',?,'media','/files/public.pdf')",(replyid,))
    authors.execute("INSERT INTO core_content_links VALUES('forum',?,'related',?,0)",(replyid,other))
    rejected(authors,"INSERT INTO core_content_links VALUES('forum',?,'related',?,1)",(rootid,replyid))
    check(authors.execute("SELECT target_id FROM core_content_links WHERE entry_id=?",(replyid,)).fetchone()==(other,),'reply can own outgoing canonical relationship')
    check(authors.execute("SELECT value FROM core_content_values WHERE entry_id=? AND field_key='media'",(replyid,)).fetchone()==('/files/public.pdf',),'reply media stored in common value table')
    check(authors.execute('PRAGMA integrity_check').fetchall()==[('ok',)] and not authors.execute('PRAGMA foreign_key_check').fetchall(),'author media schema integrity')
    # Execute the actual selection predicates and media query, including the reply mask.
    backup_php=r"require $argv[1].'/backup-selection.php'; echo json_encode(cms_backup_table_specs(),JSON_THROW_ON_ERROR);"
    backup_specs=json.loads(subprocess.check_output(['php','-d','error_reporting=-1','-r',backup_php,str(core)],text=True))
    backup_sql=(core/'backup-selection.php').read_text()
    media_sql=re.search(r"INSERT INTO backup_media SELECT r.path,max\(CASE WHEN e.mask&8 THEN 1 ELSE 0 END\).*?ON CONFLICT\(path\) DO UPDATE SET copy=max\(copy,excluded.copy\);",backup_sql,re.S)[0]
    authors.executescript('CREATE TEMP TABLE backup_entries(entry_id TEXT PRIMARY KEY,mask INTEGER); CREATE TEMP TABLE backup_media(path TEXT PRIMARY KEY,copy INTEGER); CREATE TEMP TABLE backup_pages(uid TEXT PRIMARY KEY); CREATE TEMP TABLE backup_media_modules(module_id TEXT PRIMARY KEY);')
    authors.execute("INSERT INTO core_media_claims(path) VALUES('/files/public.pdf')")
    authors.execute("INSERT INTO core_media_references VALUES('@content','catalog',?,'asset','/files/public.pdf',1)",(replyid,))
    authors.execute('INSERT INTO backup_entries VALUES(?,11)',(rootid,))
    authors.execute(media_sql)
    check(authors.execute('SELECT * FROM backup_media').fetchall()==[('/files/public.pdf',1)],'selected discussion copies attachment when media requested')
    for table in ('core_content_links','core_media_references'):
        selected=authors.execute('SELECT '+('entry_id' if table=='core_content_links' else 'record_key')+' FROM '+table+' t WHERE '+backup_specs[table]).fetchall()
        check((replyid,) in selected,'reply selection retains '+table)
    authors.execute('UPDATE backup_entries SET mask=3');authors.execute('DELETE FROM backup_media');authors.execute(media_sql)
    check(authors.execute('SELECT * FROM backup_media').fetchall()==[('/files/public.pdf',0)],'selected discussion without media records external file dependency')
    authors.execute('UPDATE backup_entries SET mask=9');authors.execute('DELETE FROM backup_media');authors.execute(media_sql)
    check(authors.execute('SELECT * FROM backup_media').fetchall()==[],'record-only scope omits reply media')
    check(authors.execute('SELECT entry_id FROM core_content_links t WHERE '+backup_specs['core_content_links']).fetchall()==[(rootid,)],'record-only scope omits reply links')
    # The actual shared feed/distribution placement query must accept a nested
    # section on a registered host without requiring a second home page.
    php=r'''require $argv[1].'/content-query.php';
    echo json_encode([cms_content_public_placement_sql(false),cms_content_public_placement_sql(true),
        cms_content_placement_path(['slug'=>'internal','route_path'=>'/community/forum']),
        cms_content_placement_path(['slug'=>'index','route_path'=>null]),
        cms_content_placement_path(['slug'=>'ordinary','route_path'=>null])],JSON_THROW_ON_ERROR);'''
    all_sql,local_sql,nested,home,ordinary=json.loads(subprocess.check_output(['php','-d','error_reporting=-1','-r',php,str(core)],text=True))
    check(nested=='/community/forum' and home=='/' and ordinary=='/ordinary','canonical path, home and ordinary fallback')
    check(db.execute(all_sql,(1,)).fetchone()[-2:]==('https://forum.example.test','/community/forum'),'cross-host distribution uses registered nested placement')
    check(db.execute(local_sql,(1,'https://forum.example.test')).fetchone()[-1]=='/community/forum','feed accepts current host placement')
    check(db.execute(local_sql,(1,'')).fetchone() is None,'feed rejects other host')
    db.execute("UPDATE core_content_access SET visibility='registered' WHERE type_key='forum'")
    check(db.execute(all_sql,(1,)).fetchone() is None and db.execute(local_sql,(1,'https://forum.example.test')).fetchone() is None,'common source revokes private scope')
    print(f'PASS: {n} direct schema {target}, field, backup and publication checks; SQLite {sqlite3.sqlite_version}.')
