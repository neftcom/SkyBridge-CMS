#!/usr/bin/env python3
"""Exercise the actual core discussion SQL on SQLite, without PDO_SQLITE."""
from document_fixture import insert_document
import json
import sqlite3
import subprocess
from pathlib import Path

root = Path(__file__).resolve().parents[1]
q = json.loads(subprocess.check_output(['php', str(root/'tests/content-discussion-query.php')]))
db = sqlite3.connect(':memory:', isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
for name in ('schema.sql','content-schema.sql','content-language.sql','site-sections.sql','content-pages.sql','content-delivery.sql','content-import.sql'):
    db.executescript((root/'system/core'/name).read_text())
n = 0

def check(ok, label):
    global n
    assert ok, label
    n += 1

# Current readers must never depend on the migration-only SQL projection.
for folder in ('system','modules','templates'):
    for path in (root/folder).rglob('*.php'):
        assert 'core_content_replies' not in path.read_text(), path
check(True,'no runtime dependency on retired projection')

for kind in ('forum','article'):
    db.execute('INSERT INTO core_content_types(type_key,title,comments) VALUES(?,?,1)',(kind,kind))
db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('board','Board','catalog')")
ids = {}
for key,kind,state,group,at in [('a','forum','published',True,0),('b','forum','pending',True,0),('c','forum','archived',True,0),('d','forum','published',False,0),('e','article','published',True,0),('f','forum','published',True,100)]:
    id_ = ids[key] = 'c-'+key*32
    insert_document(db,'INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?)',(id_,kind,key,'Body','en',state,at,1,1))
    if group:
        db.execute("INSERT INTO core_content_members(set_key,entry_id) VALUES('board',?)",(id_,))
db.execute("INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Titel')",(ids['a'],))

def comment(key,state,parent=None,locale='en'):
    number=db.execute('SELECT last_no+1 FROM core_content_reply_counter').fetchone()[0]
    kind='article' if key=='e' else 'forum'
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no,parent_reply) VALUES(?,?,'','Reply',?,?,0,2,2,?,?,?)",
               ('c-'+f'{number:032x}',kind,locale,'archived' if state=='hidden' else state,ids[key],number,parent))
    return number

a = comment('a','published')
b = comment('a','published',a,'de')
hidden = comment('a','hidden')
comment('a','published',hidden)
pending = comment('a','pending')
comment('a','published',pending)
for key in 'bcdef':
    comment(key,'published')
db.execute("UPDATE core_content_reply_counter SET last_no=90")
markers=db.execute("SELECT * FROM core_content_publications ORDER BY seq").fetchall()
check(db.execute("SELECT count(*) FROM core_content_entries WHERE thread_id IS NULL").fetchone()==(6,),'root count')
reply=db.execute("SELECT entry_id FROM core_content_entries WHERE reply_no=?",(a,)).fetchone()[0]
def reject(sql,args=()):
    try:
        insert_document(db,sql,args) if sql.startswith("INSERT INTO core_content_entries(") and ",body," in sql else db.execute(sql,args)
    except sqlite3.IntegrityError:
        check(True,'constraint')
        return
    raise AssertionError(sql)
insert="INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no,parent_reply) VALUES(?,?, '', 'Reply','en','published',0,1,1,?,?,?)"
new='c-'+'9'*32
reject(insert,(new,'article',ids['a'],91,None))
reject(insert,(new,'forum',ids['b'],91,a))
reject(insert,(new,'forum',ids['a'],a,None))
reject(insert,(new,'forum',ids['a'],91,91))
reject(insert,(new,'forum',reply,91,None))
reject("UPDATE core_content_entries SET thread_id=NULL WHERE entry_id=?",(reply,))
reject("UPDATE core_content_entries SET title='Wrong' WHERE entry_id=?",(reply,))
reject("INSERT INTO core_content_members VALUES('board',?)",(reply,))
reject("INSERT INTO core_content_publications(entry_id,opened_at) VALUES(?,1)",(reply,))
db.execute("BEGIN")
insert_document(db,insert,(new,'forum',ids['a'],91,a))
check(db.execute("SELECT last_no FROM core_content_reply_counter").fetchone()==(91,),'restore advances reply counter')
check(db.execute("SELECT * FROM core_content_publications ORDER BY seq").fetchall()==markers,'new reply not an independent publication')
db.execute("ROLLBACK")
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,reply_input) VALUES('forum','location','Place','text',1,2)")
db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('forum',?,'location','Amsterdam')",(reply,))
check(db.execute("SELECT value FROM core_content_values WHERE entry_id=?",(reply,)).fetchone()==('Amsterdam',),'reply uses common values')
reject("UPDATE core_content_fields SET reply_input=3 WHERE type_key='forum'")
reject("UPDATE core_content_fields SET public=0 WHERE type_key='forum'")
db.execute("UPDATE core_content_fields SET reply_input=0,public=0 WHERE type_key='forum'")
check(db.execute("SELECT value FROM core_content_values WHERE entry_id=?",(reply,)).fetchone()==('Amsterdam',),'disabled author input preserves data')
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES('forum','file','File','file',1)")
db.execute("UPDATE core_content_fields SET reply_input=1 WHERE type_key='forum' AND field_key='file'")
db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('forum',?,'file','/files/private.pdf')",(reply,))
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,reply_input) VALUES('forum','rating','Rating','choice',1,1)")
db.execute("INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,position) VALUES('forum','rating','good','Good',0)")
db.execute("INSERT INTO core_content_choice_values VALUES('forum',?,'rating','good',0)",(reply,))
check(db.execute("SELECT option_key FROM core_content_choice_values WHERE entry_id=?",(reply,)).fetchone()==('good',),'reply shares choice storage')
check(db.execute("SELECT 1 FROM sqlite_schema WHERE name='core_content_replies'").fetchone() is None,'retired projection absent')
check(db.execute(q['parent'],(b,ids['a'],ids['a'])).fetchone()==(1,),'visible parent accepted')
for number,thread in [(hidden,ids['a']),(hidden+1,ids['a']),(pending+1,ids['a']),(a,ids['b']),(999,ids['a'])]:
    check(db.execute(q['parent'],(number,thread,thread)).fetchone()[0]==0,'hidden, pending, foreign or missing parent rejected')
admin=db.execute(q['admin'],(ids['a'],30,0)).fetchall()
check(len(admin)==6 and {x[0]:x[3] for x in admin}[hidden]=='hidden','admin sees all moderation states')
# The unified document table has a unique subject; a LEFT JOIN preserves
# scalar lookup semantics even if a document or author is absent.
reference=q['admin'].replace('d.body','(SELECT body FROM core_content_documents WHERE subject=c.entry_id)').replace(' LEFT JOIN core_content_documents d ON d.subject=c.entry_id','')
for thread in (*ids.values(),'c-'+'f'*32):
    for size,offset in ((1,0),(2,1),(30,0),(3,99)):
        args=(thread,size,offset)
        check(db.execute(q['admin'],args).fetchall()==db.execute(reference,args).fetchall(),'admin reply join preserves rows, state, body, order and pagination')
stats=db.execute(q['stats'],(ids['a'],ids['b'])).fetchall()
check([r[:4] for r in stats]==[(ids['a'],2,None,2),(ids['b'],2,None,1)],'batched counts stay thread-scoped')
check(stats[0][4:]==(b,2) and stats[1][5]==1,'latest reply includes its visible page position')
# Latest visible activity determines the page boundary. An archived ancestor or a
# disabled discussion can never reveal hidden activity through the order.
db.execute("SAVEPOINT activity_fixture")
topic_order="SELECT e.entry_id FROM core_content_entries e JOIN core_content_types t USING(type_key) WHERE e.entry_id IN (?,?) ORDER BY "+q['activity']+" LIMIT 1"
def first_topic():
    return db.execute(topic_order,(ids['a'],ids['b'])).fetchone()[0]
db.execute("UPDATE core_content_entries SET created_at=100,publish_at=100 WHERE entry_id=?",(ids['b'],))
db.execute("UPDATE core_content_entries SET created_at=200 WHERE reply_no=?",(b,))
check(first_topic()==ids['a'],'visible nested reply raises topic')
db.execute("UPDATE core_content_entries SET state='archived' WHERE reply_no=?",(a,))
check(first_topic()==ids['b'],'reply below hidden ancestor cannot raise topic')
db.execute("UPDATE core_content_entries SET state='published' WHERE reply_no=?",(a,))
db.execute("UPDATE core_content_types SET comments=0 WHERE type_key='forum'")
check(first_topic()==ids['b'],'disabled discussion falls back to publication time')
db.execute("ROLLBACK TO activity_fixture")
db.execute("RELEASE activity_fixture")
rows = db.execute(q['search'],('de',50,'forum','board')).fetchall()
check([(r[1],r[4],r[5]) for r in rows]==[(a,'Titel',1),(b,'Titel',2)],'search sees only live public board threads and localizes titles')
check(db.execute(q['visible'],(ids['a'],)).fetchall()==[(a,),(b,)],'visible subtree')
check(db.execute(q['position'],(ids['a'],b)).fetchone()[0]==2,'visible comment position')
check(q['page_numbers']==[1,1,2,2,3],'pagination')
db.execute("UPDATE core_content_documents SET body=? WHERE subject=(SELECT entry_id FROM core_content_entries WHERE reply_no=?)",('<script>quoted</script>',a))
quotes=db.execute(q['list'],(ids['a'],2,1)).fetchall()
check(len(quotes)==1 and quotes[0][0]==b and quotes[0][6]=='<script>quoted</script>' and quotes[0][7]=='en','quote references visible parent outside current page')
check(db.execute(q['list'],(ids['a'],1,1)).fetchone()[6] is None,'root has no quote')
check(quotes[0][-3:]==(2,2,2),'one query provides count and actual page')
check(db.execute(q['list'],(ids['a'],99,1)).fetchall()==quotes,'page beyond end clamped to last')
check(db.execute(q['list'],(ids['a'],-1,1)).fetchone()[0]==a,'negative page clamped to first')
db.execute("UPDATE core_content_entries SET state='archived' WHERE reply_no=?",(a,))
empty=db.execute(q['list'],(ids['a'],10,10)).fetchall()
check(len(empty)==1 and empty[0][0] is None and empty[0][-3:]==(0,1,1),'hidden ancestor removes quoted subtree; empty page metadata retained')
db.execute("UPDATE core_content_entries SET state='published' WHERE reply_no=?",(a,))
queue=db.execute(q['queue_pending'][0],q['queue_pending'][1]).fetchall()
check(len(queue)==2 and {r[0] for r in queue}=={'entry','comment'},'one queue for pending entries and replies')
check(len(db.execute(q['queue_hidden'][0],q['queue_hidden'][1]).fetchall())==2,'archived entry and hidden reply')
db.execute("UPDATE core_content_entries SET state='archived' WHERE reply_no=?",(a,))
check(db.execute(q['search'],('de',50,'forum','board')).fetchall()==[],'hide ancestor revokes all search descendants')
db.execute("UPDATE core_content_entries SET state='published' WHERE reply_no=?",(a,))
db.execute("UPDATE core_content_entries SET discussion_closed=1 WHERE entry_id=?",(ids['a'],))
check(len(db.execute(q['search'],('de',50,'forum','board')).fetchall())==2,'closed discussion remains readable')
db.execute("UPDATE core_content_types SET comments=0 WHERE type_key='forum'")
check(db.execute(q['search'],('de',50,'forum','board')).fetchall()==[],'disabled discussions not indexed')
db.execute("UPDATE core_content_types SET comments=1 WHERE type_key='forum'")
db.execute("UPDATE core_content_entries SET state='archived' WHERE entry_id=?",(ids['a'],))
check(db.execute(q['search'],('de',50,'forum','board')).fetchall()==[],'archived entry hides replies')
try:
    insert_document(db,insert.replace("'en'","'en_XX'"),(new,'forum',ids['a'],91,None))
    raise AssertionError('unsupported language')
except sqlite3.IntegrityError:
    check(True,'language constraint')
db.execute("DELETE FROM core_content_entries WHERE entry_id=?",(reply,))
check(db.execute("SELECT reply_no FROM core_content_entries WHERE thread_id=? ORDER BY reply_no",(ids['a'],)).fetchall()==[(hidden,),(hidden+1,),(pending,),(pending+1,)],'delete reply cascades through descendants')
db.execute("DELETE FROM core_content_entries WHERE entry_id=?",(ids['a'],))
check(db.execute("SELECT count(*) FROM core_content_entries WHERE thread_id=?",(ids['a'],)).fetchone()==(0,),'delete root cascades through discussion')
check(db.execute("SELECT last_no FROM core_content_reply_counter").fetchone()==(90,),'deleting replies preserves high water')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
print(f'PASS: {n} discussion SQL and query-contract checks; SQLite {sqlite3.sqlite_version}')
