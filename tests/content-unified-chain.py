#!/usr/bin/env python3
"""Full deployed DDL chain, populated schema 30 upgrade and rollback.
The special locale rebuild follows the shipped PHP operation on an empty DB;
this isolated test does not replace the target PDO migration acceptance.
"""
import hashlib
import re
import sqlite3
import json, subprocess
from pathlib import Path

core = Path(__file__).resolve().parents[1] / 'system/core'
base = ['schema.sql','module-store.sql','access-schema.sql','content-schema.sql','content-language.sql',
        'site-sections.sql','content-pages.sql','content-access.sql','content-delivery.sql','content-import.sql','branding.sql']
locale_source = (core/'schema-locale.php').read_text()
old, new = (re.search(r'const CMS_LOCALE_'+name+r'_CHECK="([^"]+)";',locale_source)[1] for name in ('OLD','SQL'))
target = int(re.search(r'const CMS_DB_SCHEMA=(\d+);',(core/'db.php').read_text())[1])
n=0

def check(ok,label):
    global n
    assert ok,label
    n+=1

def execute_sql(db, sql):
    # executescript would implicitly commit; preserve the caller's transaction.
    statement=''
    for line in sql.splitlines(keepends=True):
        statement+=line
        if sqlite3.complete_statement(statement):
            db.execute(statement)
            statement=''
    assert not statement.strip(),statement

def locale_expand(db, sql):
    for table in re.findall(r'ALTER TABLE (\w+) EXPAND LOCALE;',sql):
        ddl=db.execute('SELECT sql FROM sqlite_schema WHERE name=?',(table,)).fetchone()[0]
        assert ddl.count(old)==1 and db.execute(f'SELECT count(*) FROM "{table}"').fetchone()==(0,)
        ddl=re.sub(r'^CREATE TABLE (?:"'+table+'"|'+table+r')(?=\s*\()', 'CREATE TABLE "cms_locale_rebuild"',ddl.replace(old,new),count=1)
        objects=db.execute("SELECT sql FROM sqlite_schema WHERE tbl_name=? AND type IN ('index','trigger') AND sql IS NOT NULL ORDER BY type,name",(table,)).fetchall()
        db.execute('PRAGMA legacy_alter_table=ON')
        db.execute(ddl)
        db.execute(f'INSERT INTO cms_locale_rebuild SELECT * FROM "{table}"')
        db.execute(f'DROP TABLE "{table}"')
        db.execute(f'ALTER TABLE cms_locale_rebuild RENAME TO "{table}"')
        for (ddl,) in objects: db.execute(ddl)
        db.execute('PRAGMA legacy_alter_table=OFF')
        assert not db.execute('PRAGMA foreign_key_check').fetchall()

def advance(db,start,end):
    for v in range(start+1,end+1):
        raw=(core/f'migrations/{v:06d}.sql').read_bytes()
        if v==28: locale_expand(db,raw.decode())
        else: execute_sql(db,raw.decode())
        db.execute('INSERT INTO core_schema_migrations(version,sha256,applied_at,checkpoint_id) VALUES(?,?,1,NULL)',(v,hashlib.sha256(raw).hexdigest()))
        db.execute(f'PRAGMA user_version={v}')
        check(not db.execute('PRAGMA foreign_key_check').fetchall(),f'foreign keys at schema {v}')

def fresh(end):
    db=sqlite3.connect(':memory:',isolation_level=None)
    db.executescript('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;')
    for file in base: db.executescript((core/file).read_text())
    db.execute('PRAGMA user_version=26')
    db.execute('BEGIN')
    advance(db,26,end)
    db.commit()
    return db

def objects(db):
    return db.execute("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,5)='core_' ORDER BY name").fetchall()

def rejected(db,sql,args=()):
    try: db.execute(sql,args)
    except sqlite3.IntegrityError:
        check(True,'invalid relationship or constraint rejected')
        return
    raise AssertionError(sql)

if __name__ == '__main__':
    clean=fresh(target)
    db=fresh(30)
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
    db.execute("INSERT INTO core_content_comments(id,entry_id,author_id,body,locale,state,created_at,revision) VALUES(2,?,1,'Reply','en','published',2,3)",(root,))
    db.execute("INSERT INTO core_content_comments(id,entry_id,parent_id,author_id,body,locale,state,created_at) VALUES(3,?,2,1,'Hidden child','de','hidden',3)",(root,))
    db.execute("INSERT INTO core_content_comments(id,entry_id,body,locale,state,created_at) VALUES(90,?,'Deleted','en','published',1)",(root,))
    db.execute('DELETE FROM core_content_comments WHERE id=90')
    db.execute('UPDATE core_content_publications SET seq=100,opened_at=7 WHERE entry_id=?',(root,))
    db.execute("INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'thread','Thread','Thread',1,1,1,0,1,'{}')",(page,))
    db.execute("INSERT INTO core_page_blocks(id,page_uid,module_id,position,config_json,enabled) VALUES(1,?,'@content',0,'{\"type\":\"forum\",\"set\":\"board\"}',1)",(page,))
    db.execute("INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES('https://forum.example.test','en',NULL)")
    db.execute("INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,host_origin,route_path) VALUES(?,1,'forum','forum','board','https://forum.example.test','/community/forum')",(page,))
    markers=db.execute('SELECT * FROM core_content_publications').fetchall()
    old_replies=db.execute('SELECT id,entry_id,parent_id,author_id,body,locale,state,created_at,revision FROM core_content_comments ORDER BY id').fetchall()
    prior=objects(db)
    db.execute('BEGIN')
    advance(db,30,target)
    db.rollback()
    check(db.execute('PRAGMA user_version').fetchone()==(30,) and objects(db)==prior,'full upgrade rollback')
    check(db.execute('SELECT count(*) FROM core_content_comments').fetchone()==(2,),'rollback retains original discussion')
    db.execute('BEGIN')
    advance(db,30,target)
    db.commit()
    check(objects(db)==objects(clean),'fresh and upgraded schema definitions identical')
    check(db.execute('SELECT version,sha256 FROM core_schema_migrations ORDER BY version').fetchall()==clean.execute('SELECT version,sha256 FROM core_schema_migrations ORDER BY version').fetchall(),'migration receipts match')
    check(db.execute('SELECT * FROM core_content_publications').fetchall()==markers,'publication marker identity and time preserved')
    check(db.execute("SELECT reply_no,thread_id,parent_reply,author_id,body,locale,CASE state WHEN 'archived' THEN 'hidden' ELSE state END,created_at,revision FROM core_content_entries WHERE thread_id IS NOT NULL ORDER BY reply_no").fetchall()==old_replies,'reply identity, parent, author, timestamps and revisions preserved')
    check(db.execute("SELECT 1 FROM sqlite_schema WHERE name='core_content_replies'").fetchone() is None,'intermediate reply view retired')
    check(db.execute('SELECT last_no FROM core_content_reply_counter').fetchone()==(90,),'deleted reply number not recycled')
    check(db.execute('SELECT count(DISTINCT parameter_key) FROM core_content_fields').fetchone()==(1,),'identical definitions consolidated')
    check(db.execute('SELECT value FROM core_content_values WHERE entry_id=?',(root,)).fetchone()==('Amsterdam',),'root value preserved')
    check(db.execute('SELECT value FROM core_content_value_translations').fetchone()==('Amsterdam DE',),'localized value preserved')
    check(db.execute('SELECT route_path FROM core_site_sections').fetchone()==('/community/forum',),'nested route retained')
    check(db.execute('SELECT permissions FROM core_account_individual_scopes').fetchone()==(35,),'individual permissions retained')
    check(db.execute('SELECT count(*) FROM core_content_history').fetchone()==(2,),'reply baseline history preserved')
    reply=db.execute('SELECT entry_id FROM core_content_entries WHERE reply_no=2').fetchone()[0]
    db.execute("UPDATE core_content_fields SET reply_input=2 WHERE type_key='forum'")
    db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('forum',?,'location','Reply place')",(reply,))
    check(db.execute('SELECT value FROM core_content_values WHERE entry_id=?',(reply,)).fetchone()==('Reply place',),'reply uses common value store')
    rejected(db,'INSERT INTO core_content_publications(entry_id,opened_at) VALUES(?,1)',(reply,))
    rejected(db,'UPDATE core_content_entries SET thread_id=NULL WHERE entry_id=?',(reply,))
    check(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)],'upgraded database integrity')
    check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'upgraded database foreign keys')
    # Every historical enabled-field mask maps to exactly its old author policy.
    profiles=fresh(36)
    for mask in range(8):
        profiles.execute('INSERT INTO core_content_types(type_key,title,author_fields,revision) VALUES(?,?,?,7)',(f'mask-{mask}',f'Mask {mask}',mask))
    profiles.execute('BEGIN')
    advance(profiles,36,37)
    profiles.rollback()
    check(profiles.execute('SELECT author_fields,revision FROM core_content_types ORDER BY type_key').fetchall()==[(i,7) for i in range(8)],'author policy migration rollback')
    profiles.execute('BEGIN')
    advance(profiles,36,37)
    profiles.commit()
    expected_profiles=[2*(i&1)+3*((i>>1)&1)+18*((i>>2)&1) for i in range(8)]
    check(profiles.execute('SELECT author_profile,revision FROM core_content_types ORDER BY type_key').fetchall()==[(i,8) for i in expected_profiles],'all previous author policies and stale-form revisions preserved')
    check('author_fields' not in {r[1] for r in profiles.execute('PRAGMA table_info(core_content_types)')},'old author policy column removed')
    for bad in (-1,27,1.5,'bad'):
        rejected(profiles,"UPDATE core_content_types SET author_profile=? WHERE type_key='mask-0'",(bad,))
    profiles.execute("INSERT INTO core_content_types(type_key,title) VALUES('new-type','New')")
    check(profiles.execute("SELECT author_profile FROM core_content_types WHERE type_key='new-type'").fetchone()==(23,),'fresh default retains original required fields')
    check(profiles.execute('PRAGMA integrity_check').fetchall()==[('ok',)],'author policy upgrade integrity')
    # Schema 38 replaces constraints in place, preserving author modes, field identity,
    # values, links and FK receipts on a populated schema 37.
    authors=fresh(37)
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
    oldmodes=authors.execute('SELECT type_key,field_key,parameter_key,author_input,reply_input FROM core_content_fields ORDER BY field_key').fetchall()
    oldvalues=authors.execute('SELECT * FROM core_content_values').fetchall();oldlinks=authors.execute('SELECT * FROM core_content_links').fetchall()
    authors.execute('BEGIN');advance(authors,37,38);authors.rollback()
    check(authors.execute('SELECT type_key,field_key,parameter_key,author_input,reply_input FROM core_content_fields ORDER BY field_key').fetchall()==oldmodes,'author modes roll back')
    rejected(authors,"UPDATE core_content_fields SET reply_input=1 WHERE field_key='media'")
    authors.execute('BEGIN');advance(authors,37,38);authors.commit()
    check(authors.execute('SELECT type_key,field_key,parameter_key,author_input,reply_input FROM core_content_fields ORDER BY field_key').fetchall()==oldmodes,'identities and author modes preserved')
    check(authors.execute('SELECT * FROM core_content_values').fetchall()==oldvalues and authors.execute('SELECT * FROM core_content_links').fetchall()==oldlinks,'existing values and links preserved')
    check(authors.execute("SELECT revision FROM core_content_types WHERE type_key='forum'").fetchone()==(2,),'stale author forms invalidated')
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
    print(f'PASS: {n} full migration chain, rollback and populated schema 30 to {target} checks; SQLite {sqlite3.sqlite_version}.')
