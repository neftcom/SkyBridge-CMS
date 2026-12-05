#!/usr/bin/env python3
"""Check language identities, fallback, ordered galleries and relational guards."""
from document_fixture import insert_document
from pathlib import Path
import sqlite3

root = Path(__file__).resolve().parents[1] / 'system/core'
db = sqlite3.connect(':memory:', isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
for name in ('schema.sql', 'content-schema.sql', 'content-language.sql','site-sections.sql','content-pages.sql'):
    db.executescript((root/name).read_text())
n = 0

def check(ok, label):
    global n
    assert ok, label
    n += 1

def reject(sql, args=()):
    try:
        db.execute(sql, args)
    except sqlite3.IntegrityError:
        check(True, 'constraint')
        return
    raise AssertionError(sql)

a, b = ('c-' + char*32 for char in 'ab')
db.execute("INSERT INTO core_content_types(type_key,title) VALUES('gallery','Gallery')")
for field, kind in [('caption','text'),('number','number'),('image','image')]:
    db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES('gallery',?,?,?)",(field,field,kind))
for id_, position in [(a,20),(b,10)]:
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,summary,body,locale,state,publish_at,created_at,updated_at,position) VALUES(?,'gallery','Source','Summary','Body','en','published',0,1,1,?)",(id_,position))
check(db.execute('SELECT entry_id FROM core_content_entries ORDER BY position,entry_id').fetchall()==[(b,),(a,)],'manual order')
db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('gallery',?,'caption','Original')",(a,))
db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value,order_key) VALUES('gallery',?,'number','10','10000210.')",(a,))
db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('gallery',?,'image','/files/user.png')",(a,))
db.execute("INSERT INTO core_content_translations(subject,locale,title,body) VALUES(?,'de','Titel','Deutsch')",(a,))
db.execute("INSERT INTO core_content_value_translations VALUES('gallery',?,'caption','de','Bildtext')",(a,))
reject("INSERT INTO core_content_translations(subject,locale) VALUES(?,'en')",(a,))
reject("UPDATE core_content_entries SET locale='de' WHERE entry_id=?",(a,))
reject("INSERT INTO core_content_translations(subject,locale) VALUES(?,'en_US')",(a,))
reject("INSERT INTO core_content_translations(subject,locale) VALUES(?,'fr')",('c-'+'f'*32,))
reject("UPDATE core_content_translations SET locale='en' WHERE entry_id=?",(a,))
reject("INSERT INTO core_content_value_translations VALUES('gallery',?,'number','de','99')",(a,))
reject("INSERT INTO core_content_value_translations VALUES('gallery',?,'image','de','/files/other.png')",(a,))
reject("INSERT INTO core_content_value_translations VALUES('gallery',?,'caption','fr','Text')",(a,))
reject("UPDATE core_content_value_translations SET field_key='number' WHERE entry_id=?",(a,))
reject("INSERT INTO core_content_value_translations VALUES('gallery',?,'caption','de','Text')",(b,))
row=db.execute("""SELECT coalesce(nullif(tr.title,''),e.title),coalesce(nullif(tr.summary,''),e.summary),
coalesce(nullif(tr.body,''),e.body) FROM core_material_document_rows e LEFT JOIN core_content_translations tr
ON tr.entry_id=e.entry_id AND tr.locale=? WHERE e.entry_id=?""",('de',a)).fetchone()
check(row==('Titel','Summary','Deutsch'),'field fallback')
check(db.execute("""SELECT coalesce(tr.value,v.value) FROM core_content_values v
LEFT JOIN core_content_value_translations tr USING(type_key,entry_id,field_key)
WHERE v.entry_id=? AND v.field_key='caption' AND tr.locale='de'""",(a,)).fetchone()[0]=='Bildtext','field translation')
db.execute("DELETE FROM core_content_translations WHERE entry_id=? AND locale='de'",(a,))
check(db.execute('SELECT count(*) FROM core_content_value_translations').fetchone()[0]==0,'remove one language')
check(db.execute("SELECT value FROM core_content_values WHERE entry_id=? AND field_key='caption'",(a,)).fetchone()[0]=='Original','source retained')
check(db.execute('SELECT count(*) FROM core_content_entries').fetchone()[0]==2,'no copied records')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
print(f'PASS: {n} language schema, ordering and identity checks; SQLite {sqlite3.sqlite_version}')
