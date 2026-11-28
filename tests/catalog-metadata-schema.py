#!/usr/bin/env python3
"""Exercise the actual shipped SQL schemas, independent of the PHP driver."""
import json
from pathlib import Path
import re
import sqlite3

root = Path(__file__).resolve().parents[1] / "system/core"
db = sqlite3.connect(":memory:", isolation_level=None)
db.executescript("PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;")
db.executescript((root / "schema.sql").read_text())
n = 0

def check(ok, label):
    global n
    assert ok, label
    n += 1

def reject(sql, args=()):
    try:
        db.execute(sql, args)
    except sqlite3.IntegrityError:
        check(True, "constraint")
        return
    raise AssertionError("Invalid input accepted: " + sql)

def schema(module, file):
    prefix = "mod_" + module + "__"
    sql = (root / file).read_text().replace("space TEXT NOT NULL,", f"space TEXT NOT NULL CHECK(space='module:{module}'),")
    return re.sub(r"\bcore_(record_rows|records|catalog_members|catalogs|catalog_by_item|material_[a-z_]+)\b", lambda m: prefix + m[1], sql)

for module in ("fixture-a", "fixture-b"):
    for file in ("module-store.sql", "catalog-store.sql", "catalog-metadata.sql"):
        db.executescript(schema(module, file))
    p = "mod_" + module + "__"
    space = "module:" + module
    db.execute(f"INSERT INTO {p}records(space,record_key,format,payload,updated_at) VALUES(?,'list.dat','rows','',1)", (space,))
    for pos, item in enumerate(("first","second")):
        db.execute(f"INSERT INTO {p}record_rows VALUES(?,'list.dat',?,?,?)", (space,item,pos,json.dumps([item,item])))
    db.execute(f"INSERT INTO {p}catalogs(scope_key,title,title_i18n) VALUES('catalog','Title','{{\"de\":\"Titel\"}}')")
    db.execute(f"INSERT INTO {p}catalog_members SELECT 'catalog',space,record_key,item_id FROM {p}record_rows")

p = "mod_fixture_a__"
space = "module:fixture-a"
a,b,c = ["k-"+x*32 for x in "abc"]
db.execute(f"INSERT INTO {p}material_categories(category_key,title) VALUES(?, 'Root'), (?, 'Other')",(a,c))
db.execute(f"INSERT INTO {p}material_categories(category_key,parent_key,title) VALUES(?,?,'Child')",(b,a))
db.execute(f"INSERT INTO {p}material_category_links VALUES(?,?,'list.dat','first'), (?,?,'list.dat','second')",(b,space,c,space))
check(db.execute(f"SELECT json_extract(title_i18n,'$.de') FROM {p}catalogs").fetchone()[0]=="Titel","catalog title")
reject(f"INSERT INTO {p}material_categories(category_key,parent_key,title) VALUES('missing','missing','Self')")
reject(f"INSERT INTO {p}material_categories(category_key,parent_key,title) VALUES('x','absent','Unknown')")
reject(f"INSERT INTO {p}material_category_links VALUES(?,?,'list.dat','first')",(b,space))
reject(f"INSERT INTO {p}material_category_links VALUES(?,?,'list.dat','first')",(a,"module:fixture-b"))
reject(f"DELETE FROM {p}material_categories WHERE category_key=?",(a,))
reject(f"DELETE FROM {p}material_categories WHERE category_key=?",(b,))
for key,kind,public,filterable,archived in (("cost","number",1,1,0),("note","text",0,0,0),("old","text",1,1,1),("desc","text",1,1,0)):
    db.execute(f"INSERT INTO {p}material_fields(field_key,title,field_type,public,filterable,archived) VALUES(?,?,?,?,?,?)",(key,key,kind,public,filterable,archived))
for key,value in (("cost","9007199254740993"),("note","secret"),("old","archived"),("desc","Беларуская мова")):
    db.execute(f"INSERT INTO {p}material_values VALUES(?,?,'list.dat','first',?)",(key,space,value))
reject(f"INSERT INTO {p}material_fields(field_key,title,field_type,public,filterable) VALUES('bad','Bad','text',0,1)")
reject(f"INSERT INTO {p}material_fields(field_key,title,field_type) VALUES('bad','Bad','code')")
reject(f"INSERT INTO {p}material_values VALUES('cost',?,'list.dat','absent','1')",(space,))
reject(f"INSERT INTO {p}material_values VALUES('cost',?,'list.dat','second','')",(space,))
reject(f"DELETE FROM {p}material_fields WHERE field_key='cost'")
check(db.execute("SELECT count(*) FROM mod_fixture_b__material_values").fetchone()[0]==0,"module separation")
cat = f"""EXISTS (WITH RECURSIVE tree(key) AS (
    SELECT category_key FROM {p}material_categories WHERE category_key=?
    UNION SELECT c.category_key FROM {p}material_categories c JOIN tree t ON c.parent_key=t.key
) SELECT 1 FROM {p}material_category_links l JOIN tree t ON t.key=l.category_key
WHERE l.item_id=r.item_id AND l.space=r.space AND l.record_key=r.record_key)"""
field = f"""EXISTS (SELECT 1 FROM {p}material_values v JOIN {p}material_fields f ON f.field_key=v.field_key
    WHERE v.item_id=r.item_id AND v.space=r.space AND v.record_key=r.record_key AND v.field_key=?
    AND f.public=1 AND f.archived=0 AND f.filterable=1
    AND CASE WHEN f.field_type IN ('text','textarea') THEN instr(v.value,?)>0 ELSE v.value=? END)"""
def find(predicate,args):
    return [r[0] for r in db.execute(f"SELECT r.item_id FROM {p}record_rows r WHERE "+predicate+" ORDER BY r.item_id",args)]
check(find(cat,(a,))==["first"],"descendants")
check(find(cat,(b,))==["first"],"direct category")
check(find(cat,(c,))==["second"],"other category")
check(find(cat+" AND "+field,(a,"cost","9007199254740993","9007199254740993"))==["first"],"combined exact decimal")
check(find(field,("cost","9007199254740992","9007199254740992"))==[],"no floating point rounding")
check(find(field,("desc","мова","мова"))==["first"],"unicode substring")
check(find(field,("note","secret","secret"))==[],"private attribute")
check(find(field,("old","archived","archived"))==[],"archived attribute")
check([r[0] for r in db.execute(f"SELECT f.field_key FROM {p}material_fields f JOIN {p}material_values v ON v.field_key=f.field_key WHERE v.item_id='first' AND f.public=1 AND f.archived=0 ORDER BY f.field_key")]==["cost","desc"],"public values")
db.execute("BEGIN")
db.execute(f"DELETE FROM {p}record_rows WHERE item_id='first'")
check(db.execute(f"SELECT count(*) FROM {p}material_values").fetchone()[0]==0,"cascade values")
check(find(cat,(a,))==[],"cascade category links")
db.execute("ROLLBACK")
check(find(cat,(a,))==["first"],"rollback restores classifications")
check(db.execute("PRAGMA foreign_key_check").fetchall()==[],"foreign keys")
print(f"PASS: {n} metadata SQL checks; SQLite {sqlite3.sqlite_version}")
