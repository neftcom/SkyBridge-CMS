#!/usr/bin/env python3
"""Check core-owned content SQL independently of the PHP driver."""
from document_fixture import insert_document
import sqlite3
from pathlib import Path

root = Path(__file__).resolve().parents[1] / 'system/core'
db = sqlite3.connect(':memory:', isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
for name in ('schema.sql', 'content-schema.sql','content-language.sql','site-sections.sql','content-pages.sql', 'content-import.sql'):
    db.executescript((root / name).read_text())
n = 0


def check(ok, label):
    global n
    assert ok, label
    n += 1


def reject(sql, args=()):
    try:
        insert_document(db,sql,args) if sql.startswith("INSERT INTO core_content_entries(") and ",body," in sql else db.execute(sql, args)
    except sqlite3.IntegrityError:
        check(True, 'constraint')
        return
    raise AssertionError('Accepted invalid write: ' + sql)


def entry(char, kind, state='published', at=0):
    identity = 'c-' + char * 32
    insert_document(db,'INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?)',
               (identity, kind, char, '<p>text</p>', 'en', state, at, 1, 1))
    return identity


for kind in ('article', 'forum', 'disabled'):
    db.execute('INSERT INTO core_content_types(type_key,title) VALUES(?,?)', (kind, kind))
db.execute("UPDATE core_content_types SET enabled=0 WHERE type_key='disabled'")
for kind, field, public in (('article', 'cost', 1), ('article', 'secret', 0), ('forum', 'topic', 1)):
    db.execute('INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable) VALUES(?,?,?,?,?,?)',
               (kind, field, field, 'text', public, public))
reject("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable) VALUES('article','bad','Bad','text',0,1)")
a = entry('a', 'article')
b = entry('b', 'forum')
c = entry('c', 'article', 'draft')
d = entry('d', 'article', at=100)
e = entry('e', 'disabled')
f = entry('f', 'article', 'archived')
reject("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES('bad','article','Bad','','en','published',0,1,1)")
reject('INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES(?,?,?,?)', ('forum', a, 'topic', 'x'))
reject('INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES(?,?,?,?)', ('article', a, 'topic', 'x'))
reject('INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES(?,?,?,?)', ('article', a, 'cost', ''))
db.execute('INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES(?,?,?,?)', ('article', a, 'cost', '9007199254740993'))
db.execute('INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES(?,?,?,?)', ('article', a, 'secret', 'private'))
reject("DELETE FROM core_content_fields WHERE type_key='article' AND field_key='cost'")
for key, parent, kind in (('root', None, 'catalog'), ('child', 'root', 'catalog'), ('other', None, 'category')):
    db.execute('INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES(?,?,?,?)', (key, parent, key, kind))
reject("INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES('self','self','Self','catalog')")
for key, identity in (('child', a), ('other', a), ('root', b), ('child', c), ('child', d), ('child', e), ('child', f)):
    db.execute('INSERT INTO core_content_members VALUES(?,?)', (key, identity))
reject('INSERT INTO core_content_members VALUES(?,?)', ('child', a))
reject("DELETE FROM core_content_sets WHERE set_key='root'")
public = "t.enabled=1 AND e.state='published' AND e.publish_at<=?"
from_ = ' FROM core_content_entries e JOIN core_content_types t USING(type_key) WHERE '
subtree = '''EXISTS (WITH RECURSIVE tree(key) AS (
    SELECT set_key FROM core_content_sets WHERE set_key=?
    UNION SELECT c.set_key FROM core_content_sets c JOIN tree t ON c.parent_key=t.key
) SELECT 1 FROM core_content_members m JOIN tree t ON t.key=m.set_key WHERE m.entry_id=e.entry_id)'''


def find(where, args):
    return [r[0] for r in db.execute('SELECT e.entry_id' + from_ + where + ' ORDER BY e.entry_id', args)]


check(find(public, (50,)) == [a, b], 'publication policy')
check(find(public + ' AND ' + subtree, (50, 'root')) == [a, b], 'descendant selection across types')
check(find(public + ' AND ' + subtree, (50, 'other')) == [a], 'one entry, multiple groupings')
check(find(public + " AND e.type_key='article' AND " + subtree, (50, 'root')) == [a], 'type AND grouping')
check(find(public, (100,)) == [a, b, d], 'scheduled publication')
check(db.execute('SELECT count(*) FROM core_content_entries').fetchone()[0] == 6, 'no copies in placements')
check(db.execute('SELECT v.field_key FROM core_content_values v JOIN core_content_fields f USING(type_key,field_key) WHERE v.entry_id=? AND f.public=1 AND f.archived=0 AND f.searchable=1', (a,)).fetchall() == [('cost',)], 'private field excluded')
db.execute("INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES('material',?,?,?,?)", (a, 1, '{}', 1))
reject("INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES('material',?,?,?,?)", (a, 1, '{}', 2))
reject("INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES('material',?,?,?,?)", (a, 2, '[]', 2))


def comment(identity, parent, state):
    number = db.execute('SELECT last_no+1 FROM core_content_reply_counter').fetchone()[0]
    kind = db.execute('SELECT type_key FROM core_content_entries WHERE entry_id=?',(identity,)).fetchone()[0]
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,publish_at,state,created_at,updated_at,thread_id,reply_no,parent_reply) VALUES(?,?,'','comment','en',0,?,1,1,?,?,?)",
               ('c-'+f'{number:032x}',kind,'archived' if state=='hidden' else state,identity,number,parent))
    return number

p = comment(a, None, 'published')
child = comment(a, p, 'published')
hidden = comment(a, None, 'hidden')
comment(a, hidden, 'published')
comment(a, None, 'pending')
try:
    comment(b,p,'published')
    raise AssertionError('cross-thread parent accepted')
except sqlite3.IntegrityError:
    pass
reject('UPDATE core_content_entries SET parent_reply=? WHERE reply_no=?',(child,p))
visible = """WITH RECURSIVE visible(id) AS (
 SELECT reply_no FROM core_content_entries WHERE thread_id=? AND parent_reply IS NULL AND state='published'
 UNION ALL SELECT c.reply_no FROM core_content_entries c JOIN visible v ON c.parent_reply=v.id WHERE c.thread_id=? AND c.state='published'
) SELECT id FROM visible ORDER BY id"""
check(db.execute(visible, (a, a)).fetchall() == [(p,), (child,)], 'hidden and pending subtrees excluded')
db.execute('BEGIN')
db.execute('DELETE FROM core_content_entries WHERE entry_id=?', (a,))
for table in ('values', 'members'):
    check(db.execute('SELECT count(*) FROM core_content_' + table + ' WHERE entry_id=?', (a,)).fetchone()[0] == 0, 'cascade ' + table)
check(db.execute("SELECT count(*) FROM core_history_snapshots WHERE kind='material' AND subject=?",(a,)).fetchone()==(0,), 'cascade history')
check(db.execute('SELECT count(*) FROM core_content_entries WHERE thread_id=?',(a,)).fetchone()==(0,), 'cascade replies')
db.execute('ROLLBACK')
check(find(public + ' AND ' + subtree, (50, 'other')) == [a], 'rollback preserves membership')
check(db.execute('PRAGMA foreign_key_check').fetchall() == [], 'foreign keys')
# Shared typed file/image values and safe author input.
db.execute("INSERT INTO core_content_types(type_key,title,allow_create,submit_moderated) VALUES('gallery','Gallery',0,1)")
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES('gallery','image','Image','image',1)")
reject("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable) VALUES('gallery','bad','Bad','file',1,1)")
reject("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,author_input) VALUES('gallery','bad','Bad','image',1,3)")
reject("INSERT INTO core_content_fields(type_key,field_key,title,field_type,author_input) VALUES('gallery','bad','Bad','text',1)")
reject("UPDATE core_content_types SET allow_create=2 WHERE type_key='gallery'")
reject("UPDATE core_content_types SET submit_moderated=2 WHERE type_key='gallery'")
g = entry('1','gallery')
db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('gallery',?,'image','/files/user.png')",(g,))
pending = entry('2','gallery','pending')
check(pending not in find(public,(50,)), 'pending object not public')
db.execute("UPDATE core_content_entries SET discussion_closed=1 WHERE entry_id=?",(a,))
reject("UPDATE core_content_entries SET discussion_closed=2 WHERE entry_id=?",(a,))
check(db.execute("SELECT discussion_closed FROM core_content_entries WHERE entry_id=?",(a,)).fetchone()[0]==1,'close flag')
# Clone only definitions; content remains in original type.
db.execute("INSERT INTO core_content_types(type_key,title,title_i18n,enabled,comments,moderated,allow_create,submit_moderated) SELECT 'gallery-copy',title,title_i18n,1,comments,moderated,allow_create,submit_moderated FROM core_content_types WHERE type_key='gallery'")
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,required,public,searchable,archived,position,author_input) SELECT 'gallery-copy',field_key,title,field_type,required,public,searchable,archived,position,author_input FROM core_content_fields WHERE type_key='gallery'")
check(db.execute("SELECT field_type FROM core_content_fields WHERE type_key='gallery-copy'").fetchone()[0]=='image','copy definition')
check(db.execute("SELECT count(*) FROM core_content_entries WHERE type_key='gallery-copy'").fetchone()[0]==0,'do not copy records')
reject("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('gallery-copy',?,'image','/files/user.png')",(g,))
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'new foreign keys')
# Single and multiple relationships share one normalized indexed table.
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,target_type) VALUES('article','related','Related','reference',1,'forum')")
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,target_type) VALUES('article','related-many','Many','references',1,'forum')")
b2=entry('7','forum')
link="INSERT INTO core_content_links(type_key,entry_id,field_key,target_id,position) VALUES('article',?,?,?,?)"
db.execute(link,(a,'related',b,0))
db.execute(link,(a,'related-many',b2,0))
db.execute(link,(a,'related-many',b,1))
check(db.execute("SELECT target_id FROM core_content_links WHERE entry_id=? AND field_key='related-many' ORDER BY position",(a,)).fetchall()==[(b2,),(b,)],'ordered multi-links')
check(db.execute("SELECT field_key FROM core_content_links WHERE target_id=? ORDER BY field_key",(b,)).fetchall()==[('related',),('related-many',)],'reverse lookup')
reject(link,(a,'related',b2,1))
reject(link,(a,'related-many',b,2))
reject(link,(a,'related-many',a,2))
reject(link,(a,'related-many',g,2))
reject(link,(a,'related-many','c-'+'9'*32,2))
reject(link,(a,'cost',b,0))
reject("UPDATE core_content_links SET target_id=? WHERE entry_id=? AND field_key='related'",(b2,a))
reject("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('article',?,'related',?)",(a,b))
reject("UPDATE core_content_fields SET target_type='gallery' WHERE type_key='article' AND field_key='related-many'")
reject("UPDATE core_content_entries SET type_key='gallery' WHERE entry_id=?",(b,))
reject("DELETE FROM core_content_entries WHERE entry_id=?",(b,))
reject("UPDATE core_content_fields SET field_type='text' WHERE type_key='article' AND field_key='related'")
reject("UPDATE core_content_fields SET searchable=1 WHERE type_key='article' AND field_key='related-many'")
reject("UPDATE core_content_fields SET author_input=3 WHERE type_key='article' AND field_key='related-many'")
db.execute('BEGIN')
db.execute("DELETE FROM core_content_entries WHERE entry_id=?",(a,))
check(db.execute("SELECT count(*) FROM core_content_links WHERE entry_id=?",(a,)).fetchone()[0]==0,'source removal cascades links')
db.execute('ROLLBACK')
check(db.execute("SELECT count(*) FROM core_content_links WHERE entry_id=?",(a,)).fetchone()[0]==3,'rollback preserves all links')
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable) VALUES('article','price','Price','number',1,1)")
reject("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('article',?,'price','10')",(a,))
db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value,order_key) VALUES('article',?,'price','10','10000210.')",(a,))
check(db.execute("SELECT entry_id FROM core_content_values WHERE type_key='article' AND field_key='price' AND order_key>?",('1000019.',)).fetchall()==[(a,)],'indexed numeric ordering')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'reference foreign keys')
# Choice dictionaries, stable keys, cardinality, referential integrity.
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable) VALUES('article','status','Status','choice',1,1)")
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable) VALUES('article','skills','Skills','choices',1,1)")
for field in ('status','skills'):
    for pos,key in enumerate(('first','second')):
        db.execute("INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,position) VALUES('article',?,?,?,?)",(field,key,key,pos))
opt="INSERT INTO core_content_choice_options(type_key,field_key,option_key,title,position) VALUES('article',?,?,?,?)"
val="INSERT INTO core_content_choice_values(type_key,entry_id,field_key,option_key,position) VALUES('article',?,?,?,?)"
db.execute(val,(a,'status','first',0))
db.execute(val,(a,'skills','second',0))
db.execute(val,(a,'skills','first',1))
check(db.execute("SELECT option_key FROM core_content_choice_values WHERE entry_id=? AND field_key='skills' ORDER BY position",(a,)).fetchall()==[('second',),('first',)],'ordered multi-choice')
check(db.execute("SELECT entry_id FROM core_content_choice_values WHERE type_key='article' AND field_key='skills' AND option_key='first'").fetchall()==[(a,)],'indexed choice filter')
reject(val,(a,'status','second',1))
reject(val,(a,'status','second',0))
reject(val,(a,'skills','missing',2))
reject(val,(a,'skills','first',2))
reject(val,(a,'skills','second',1))
reject(opt,('price','illegal','Invalid',0))
reject(opt,('skills','Bad key','Invalid',2))
reject("UPDATE core_content_choice_values SET option_key='second' WHERE entry_id=? AND field_key='status'",(a,))
reject("UPDATE core_content_choice_options SET option_key='renamed' WHERE type_key='article' AND field_key='status' AND option_key='first'")
reject("DELETE FROM core_content_choice_options WHERE type_key='article' AND field_key='status' AND option_key='first'")
reject("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('article',?,'status','first')",(a,))
db.execute("UPDATE core_content_choice_options SET title='Renamed' WHERE type_key='article' AND field_key='status' AND option_key='first'")
check(db.execute("SELECT o.title FROM core_content_choice_values v JOIN core_content_choice_options o USING(type_key,field_key,option_key) WHERE v.entry_id=? AND v.field_key='status'",(a,)).fetchone()==('Renamed',),'rename preserves stable selection')
db.execute('BEGIN')
db.execute("DELETE FROM core_content_entries WHERE entry_id=?",(a,))
check(db.execute("SELECT count(*) FROM core_content_choice_values WHERE entry_id=?",(a,)).fetchone()[0]==0,'entry removal cascades choices')
db.execute('ROLLBACK')
check(db.execute("SELECT count(*) FROM core_content_choice_values WHERE entry_id=?",(a,)).fetchone()[0]==3,'rollback preserves choices')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'choice foreign keys')
print(f'PASS: {n} core content SQL checks; SQLite {sqlite3.sqlite_version}')
