#!/usr/bin/env python3
"""Execute the actual generated SQL and projection; count the core batch reader calls."""
import sqlite3
import json
import subprocess
from pathlib import Path
root=Path(__file__).resolve().parents[1]
file=root/'system/core/content-values.php'
db=sqlite3.connect(':memory:')
db.row_factory=sqlite3.Row
db.executescript("""
CREATE TABLE core_content_fields(type_key,field_key,title,title_i18n,field_type,parameter_key,position,public,archived,searchable);
CREATE TABLE core_content_values(type_key,entry_id,field_key,value);
CREATE TABLE core_content_links(type_key,entry_id,field_key,target_id,position);
CREATE TABLE core_content_choice_values(type_key,entry_id,field_key,option_key,position);
CREATE TABLE core_content_choice_options(type_key,field_key,option_key,title,title_i18n);
CREATE TABLE core_content_value_translations(type_key,entry_id,field_key,locale,value);
""")
ids=['c-'+'a'*32,'c-'+'b'*32]
fields=[('fixture','place','Place','{"de":"Ort"}','text','p-place',2,1,0,1),
        ('fixture','related','Related','{}','references','p-link',0,1,0,0),
        ('fixture','rating','Rating','{}','choices','p-rating',1,1,0,1),
        ('fixture','secret','Secret','{}','text','p-secret',0,0,0,0),
        ('fixture','old','Archived','{}','text','p-old',3,1,1,1),
        ('other','place','Other','{}','text','p-other',0,1,0,1)]
db.executemany('INSERT INTO core_content_fields VALUES(?,?,?,?,?,?,?,?,?,?)',fields)
db.executemany('INSERT INTO core_content_values VALUES(?,?,?,?)',[
 ('fixture',ids[0],'place','Amsterdam'),('fixture',ids[0],'secret','Private'),('fixture',ids[0],'old','Retired'),
 ('other',ids[1],'place','Other'),('fixture',ids[1],'place','Different object')])
db.executemany('INSERT INTO core_content_links VALUES(?,?,?,?,?)',[('fixture',ids[0],'related','c-second',1),('fixture',ids[0],'related','c-first',0)])
db.executemany('INSERT INTO core_content_choice_options VALUES(?,?,?,?,?)',[
 ('fixture','rating','a','Alpha','{"de":"Alfa"}'),('fixture','rating','b','Beta','{"de":"Bêta"}')])
db.executemany('INSERT INTO core_content_choice_values VALUES(?,?,?,?,?)',[('fixture',ids[0],'rating','a',1),('fixture',ids[0],'rating','b',0)])
db.execute("INSERT INTO core_content_value_translations VALUES('fixture',?,'place','de','Amsterdam DE')",(ids[0],))
php=r"""
function cms_language($value){return $value;}
function cms_content_field_types(){return ['text','file','image','choice','choices','references'];}
function cms_content_media_type($type){return in_array($type,['file','image'],true);}
function cms_content_choice_type($type){return in_array($type,['choice','choices'],true);}
function cms_text_version($title,$map,$locale,$max){return json_decode($map,true)[$locale]??$title;}
require $argv[1];
$args=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
class FixturePDO extends PDO {public function __construct(){}}
$queries=[];
function cms_query(PDO $db,string $sql,array $args): iterable {global $queries;$queries[]=[$sql,$args];return [];}
$result=match($argv[2]) {
    'query'=>cms_content_value_query(...$args),
    'model'=>cms_content_value_models(...$args),
    'media-plan'=>(function() use($args,&$queries){cms_content_media_values_many(new FixturePDO(),...$args);return $queries;})(),
    'plan'=>(function() use($args,&$queries){cms_content_values_many(new FixturePDO(),...$args);return $queries;})(),
    default=>throw new LogicException('Invalid fixture mode.')
};
echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
"""
def call(mode,args):
    r=subprocess.run(['php','-d','error_reporting=-1','-r',php,str(file),mode],input=json.dumps(args),capture_output=True,text=True,check=True)
    assert not r.stderr,r.stderr
    return json.loads(r.stdout)
def values(public,search,locale):
    sql,args=call('query',[[['fixture',ids[0]]],public,search,locale])
    rows=[dict(r) for r in db.execute(sql,args)]
    return call('model',[rows,search,locale])['fixture'][ids[0]]
n=0
def check(ok,label):
    global n
    assert ok,label
    n+=1
for locale in (None,'de'):
    for public in (False,True):
        for search in (False,True):
            rows=values(public,search,locale)
            expected=['rating','place'] if search else ['related','rating','place'] if public else ['related','secret','rating','place','old']
            check(list(rows)==expected,'one stable order and visibility')
            check(rows['place']['title']==('Ort' if locale else 'Place') and rows['place']['value']==('Amsterdam DE' if locale else 'Amsterdam'),'localized scalar')
            check(rows['place']['parameter_key']=='p-place','parameter identity')
            labels=['Bêta','Alfa'] if locale else ['Beta','Alpha']
            check(rows['rating']['choice_labels']==labels and rows['rating']['value']==('\n'.join(labels) if search else 'b\na'),'ordered choice projection')
            if not search:
                check(rows['related']['value']=='c-first\nc-second','ordered reference projection')
            check(all('option_title' not in row and 'title_i18n' not in row for row in rows.values()),'no internal metadata in projection')
db.execute("UPDATE core_content_fields SET public=0,searchable=0 WHERE field_key='rating'")
check(list(values(True,False,'de'))==['related','place'],'revocation immediate')
# The runtime batch planner executes the same prepared query for 1 and 20
# selected objects, including mixed types and duplicate identities. Python's
# SQLite executes the exact generated SQL; this is not PDO/HTTP acceptance.
extra_ids = ['c-'+format(i,'032x') for i in range(1,402)]
db.executemany('INSERT INTO core_content_values VALUES(?,?,?,?)', [('fixture',i,'place','Row '+i) for i in extra_ids])
for amount,queries in ((0,0),(1,1),(20,1),(401,2)):
    entries=[{'type_key':'fixture','entry_id':i} for i in extra_ids[:amount]]
    if entries: entries += entries[:1] # repeated pair is not duplicated
    plan=call('plan',[entries,True,False,'de'])
    check(len(plan)==queries,f'{amount} selected objects: expected {queries} value queries')
    rows=[dict(row) for sql,args in plan for row in db.execute(sql,args)]
    actual=call('model',[rows,False,'de'])
    found=actual.get('fixture',{}) if actual else {}
    check(len(found)==amount and all(found[i]['place']['value']=='Row '+i for i in extra_ids[:amount]),'all pairs returned exactly once, including chunk boundary')
    check(all(len(args)<=801 for _,args in plan),'bind variables bounded without truncation')
# Same field key and same object ID in different types must not mix, even
# when the fixture deliberately permits identities stricter production SQL rejects.
db.execute('INSERT INTO core_content_values VALUES(?,?,?,?)',('other',ids[0],'place','Other type only'))
entries=[{'type_key':'fixture','entry_id':ids[0]}, {'type_key':'other','entry_id':ids[0]}, {'type_key':'fixture','entry_id':ids[1]}]
plan=call('plan',[entries,True,False,'de'])
check(len(plan)==1,'mixed types in same query')
rows=[dict(row) for sql,args in plan for row in db.execute(sql,args)]
models=call('model',[rows,False,'de'])
check(models['fixture'][ids[0]]==values(True,False,'de'),'batch and single identical')
check(models['fixture'][ids[1]]['place']['value']=='Different object','second object remains separate')
check(models['other'][ids[0]]['place']['value']=='Other type only','same identity in different type not mixed')
check(all('type_key' not in row and 'entry_id' not in row for group in models.values() for record in group.values() for row in record.values()),'no internal batch identifiers leaked')
db.execute("UPDATE core_content_fields SET public=0 WHERE type_key='fixture' AND field_key='place'")
rows=[dict(row) for sql,args in plan for row in db.execute(sql,args)]
models=call('model',[rows,False,'de'])
check('place' not in models['fixture'][ids[0]] and ids[1] not in models['fixture'] and models['other'][ids[0]]['place']['value']=='Other type only','field revocation reflected immediately in next batch')
# Media-only SQL is the same projection but must not touch the two list stores.
media_fields=[
 ('fixture','photo','Photo','{"de":"Bild"}','image','p-photo',4,1,0,0),
 ('fixture','attachment','File','{}','file','p-file',5,1,0,0),
 ('fixture','private_file','Private file','{}','file','p-private-file',6,0,0,0),
 ('fixture','archived_photo','Archived photo','{}','image','p-archived-photo',7,1,1,0)]
db.executemany('INSERT INTO core_content_fields VALUES(?,?,?,?,?,?,?,?,?,?)',media_fields)
db.executemany('INSERT INTO core_content_values VALUES(?,?,?,?)',[
 ('fixture',ids[0],f[1],'/files/'+f[1]) for f in media_fields])
db.execute("INSERT INTO core_content_value_translations VALUES('fixture',?,'attachment','de','/files/localized')",(ids[0],))
for locale in (None,'de'):
    for public in (False,True):
        sql,args=call('query',[[['fixture',ids[0]]],public,False,locale,True])
        rows=[dict(r) for r in db.execute(sql,args)]
        check(not any(t in sql for t in ('core_content_links','core_content_choice_values','core_content_choice_options')),'no list table reads for media')
        models=call('model',[rows,False,locale])['fixture'][ids[0]]
        full=values(public,False,locale)
        expected={key:field for key,field in full.items() if field['field_type'] in ('file','image')}
        check(models==expected,'narrow projection equals prior media filtering')
        check(list(models)==(['photo','attachment'] if public else ['photo','attachment','private_file','archived_photo']),'media ordering and visibility')
        check(models['attachment']['value']==('/files/localized' if locale else '/files/attachment'),'same locale fallback')
        check(models['photo']['title']==('Bild' if locale else 'Photo'),'same localized title')
for amount,count in ((0,0),(1,1),(20,1),(401,2)):
    entries=[{'type_key':'fixture','entry_id':i} for i in extra_ids[:amount]]
    plan=call('media-plan',[entries,True,'de'])
    check(len(plan)==count,'media batch query count')
    check(all(len(args)<=803 for _,args in plan),'bounded media bindings')
    check(all(not list(db.execute(sql,args)) for sql,args in plan),'non-media values excluded')
db.execute("UPDATE core_content_fields SET public=0 WHERE type_key='fixture' AND field_key='attachment'")
sql,args=call('query',[[['fixture',ids[0]]],True,False,None,True])
check([r['field_key'] for r in db.execute(sql,args)]==['photo'],'media visibility revocation on next query')
print(f'PASS: {n} common value projection and query-count scenarios; SQLite {sqlite3.sqlite_version}; 1/20 objects: 1 value query; 401 objects: 2.')
