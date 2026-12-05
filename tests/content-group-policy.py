#!/usr/bin/env python3
"""Exercise the shared group policy, actual page gate and classification SQL."""
from document_fixture import insert_document
import json, sqlite3, subprocess
from pathlib import Path
root=Path(__file__).resolve().parents[1]
core=root/'system/core'
php=r'''require $argv[1].'/site-section-routes.php';
$gate=cms_content_group_gate_sql();
$from=" FROM core_content_entries e JOIN core_content_types t USING(type_key) WHERE t.enabled=1 AND e.state='published' AND ".$gate;
echo json_encode(['gate'=>$gate,'public'=>cms_content_group_predicate(true),'admin'=>cms_content_group_predicate(false),'pages'=>cms_content_page_active_sql(),'browse'=>cms_content_browse_groups_sql($from.' AND '.cms_content_group_predicate(true)),'fields'=>cms_content_browse_fields_sql($from.' AND '.cms_content_group_predicate(true),false),'shared'=>cms_content_browse_fields_sql($from,true),'choices'=>cms_content_browse_choices_sql($from.' AND '.cms_content_group_predicate(true),false),'shared_choices'=>cms_content_browse_choices_sql($from,true)],JSON_THROW_ON_ERROR);'''
q=json.loads(subprocess.check_output(['php','-d','error_reporting=-1','-r',php,str(core)],text=True))
db=sqlite3.connect(':memory:',isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;')
for file in ('schema.sql','content-schema.sql','content-language.sql','site-sections.sql','content-pages.sql'):
    db.executescript((core/file).read_text())
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
def reject(sql,args=()):
    try:db.execute(sql,args)
    except sqlite3.IntegrityError:ck(True,'constraint');return
    raise AssertionError(sql)
for kind,required in [('catalog-fixture',1),('normal',0)]:
    db.execute('INSERT INTO core_content_types(type_key,title,catalog_required) VALUES(?,?,?)',(kind,kind,required))
for key,parent,kind,visible in [('open',None,'catalog',1),('child','open','catalog',1),('closed',None,'catalog',0),('hidden-child','closed','catalog',1),('class',None,'category',1),('class-child','class','category',1),('private-class',None,'category',0),('unused',None,'category',1)]:
    db.execute('INSERT INTO core_content_sets(set_key,parent_key,title,kind,public) VALUES(?,?,?,?,?)',(key,parent,key,kind,visible))
ids={k:'c-'+k*32 for k in 'abcdef'}
for k,id in ids.items():
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,'Text','en','published',0,1,1)",(id,'normal' if k=='f' else 'catalog-fixture',k))
for k,groups in {'a':['child','class-child','private-class'],'b':['hidden-child','class-child'],'c':['closed','open'],'d':['class-child'],'f':['closed']}.items():
    for group in groups:db.execute('INSERT INTO core_content_members VALUES(?,?)',(group,ids[k]))
from_= ' FROM core_content_entries e JOIN core_content_types t USING(type_key) WHERE '
def selected(where,args=()):return ''.join(r[0] for r in db.execute('SELECT e.title'+from_+where+' ORDER BY e.title',args))
ck(selected(q['gate'])=='acf','required catalog must be open; ordinary type unchanged')
ck(selected(q['gate']+' AND '+q['public'],('open',))=='ac','open tree includes public descendants')
ck(selected(q['public'],('closed',))=='','closed root cannot be browsed')
ck(selected(q['public'],('hidden-child',))=='','direct child cannot bypass closed ancestor')
ck(selected(q['admin'],('closed',))=='bcf','administrator retains closed records')
ck(selected(q['gate']+' AND '+q['public'],('class',))=='a','classification cannot grant publication')
ck(selected(q['public'],('missing',))=='','missing scope fails closed')
ck({r[0] for r in db.execute(q['browse'],('open',))}=={'open','child','class','class-child'},'browse only visible used classifications and ancestors')
# The PHP query is exercised against the real schema, not a copied SQL expression.
for typ,key,kind,public,searchable,archived in [('catalog-fixture','number','number',1,1,0),('catalog-fixture','secret','text',0,0,0),('catalog-fixture','retired','text',1,1,1),('catalog-fixture','display','text',1,0,0),('catalog-fixture','image','image',1,0,0),('normal','other','text',1,1,0)]:
    db.execute('INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable,archived) VALUES(?,?,?,?,?,?,?)',(typ,key,key,kind,public,searchable,archived))
ck([r[0] for r in db.execute(q['fields'],('open',))]==['number'],'only eligible local searchable field')
expected={'@'+r[0] for r in db.execute("SELECT parameter_key FROM core_content_fields WHERE field_key IN ('number','other')")}
ck({r[0] for r in db.execute(q['shared'])}==expected,'mixed collection uses shared parameter identity')
ck(db.execute(q['fields'],('closed',)).fetchall()==[],'closed catalog exposes no filter fields')
# A shared parameter is intentional; coincidentally named local fields do not merge.
for typ,key,public,searchable,archived in [('catalog-fixture','status',1,1,0),('catalog-fixture','hidden',0,0,0),('catalog-fixture','display-choice',1,0,0),('catalog-fixture','archived-choice',1,1,1),('normal','other-choice',1,1,0)]:
    db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable,archived) VALUES(?,?,?,'choice',?,?,?)",(typ,key,key,public,searchable,archived))
    db.execute('INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,title_i18n,position) VALUES(?,?,?,?,?,0)',(typ,key,'ready',key,'{"ru":"Готово"}'))
rows=db.execute(q['choices'],('open',)).fetchall()
ck(rows==[('status','ready','status','{"ru":"Готово"}')],'only eligible choice labels from selected types')
ck(db.execute(q['choices'],('closed',)).fetchall()==[],'closed selection cannot expose choice labels')
expected={'@'+r[0] for r in db.execute("SELECT parameter_key FROM core_content_fields WHERE field_key IN ('status','other-choice')")}
ck({r[0] for r in db.execute(q['shared_choices'])}==expected,'mixed choices use parameter identity')
labels_php=r'''require $argv[1].'/content-groups.php';require $argv[1].'/localized-text.php';echo json_encode(cms_content_browse_choice_labels(json_decode($argv[2],true,512,JSON_THROW_ON_ERROR),'ru'),JSON_THROW_ON_ERROR);'''
labels=[dict(zip(('selector','option_key','title','title_i18n'),r)) for r in rows]
labels += [labels[0],dict(labels[0],title_i18n='{"ru":"Доступно"}')]
rendered=json.loads(subprocess.check_output(['php','-d','error_reporting=-1','-r',labels_php,str(core),json.dumps(labels)],text=True))
ck(rendered=={'status':{'ready':'Готово / Доступно'}},'localized labels de-duplicate without changing keys')
uid='1'*32
insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'entry','','',1,1,1,0,1,'{\"source_html\":\"\",\"page_view\":\"simple\",\"layout\":[],\"page_blocks\":[],\"summary\":\"\"}')",(uid,))
db.execute("INSERT INTO core_content_pages VALUES(?,?,'card')",(uid,ids['a']))
ck(db.execute('SELECT slug FROM core_pages p WHERE '+q['pages']).fetchall()==[('entry',)],'direct page follows open membership')
db.execute("UPDATE core_content_sets SET public=0 WHERE set_key='open'")
ck(selected(q['gate'])=='f','closure immediately revokes publication')
ck(db.execute('SELECT slug FROM core_pages p WHERE '+q['pages']).fetchall()==[],'direct page also hidden')
ck(db.execute(q['browse'],('open',)).fetchall()==[],'closed tree reveals no classification')
ck(db.execute(q['fields'],('open',)).fetchall()==[],'closed tree reveals no filter fields')
ck(db.execute(q['choices'],('open',)).fetchall()==[],'closing ancestor revokes choice labels')
ck(selected(q['admin'],('open',))=='ac','all data still available to administrator')
db.execute("UPDATE core_content_sets SET public=1 WHERE set_key='open'")
ck(selected(q['gate'])=='acf','reopening restores live content')
# Corrupted cycle must fail closed even if SQL was written outside the editor.
db.execute("UPDATE core_content_sets SET parent_key='child' WHERE set_key='open'")
ck(selected(q['gate'])=='f' and selected(q['public'],('child',))=='','cycle cannot create public roots')
ck(selected(q['admin'],('child',))=='ac','recursive admin query terminates on repeated nodes')
reject("UPDATE core_content_sets SET public=2 WHERE set_key='open'")
reject("UPDATE core_content_types SET catalog_required=2 WHERE type_key='normal'")
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
print(f'PASS: {n} canonical catalog visibility, ancestor and direct-page checks; SQLite {sqlite3.sqlite_version}.')
