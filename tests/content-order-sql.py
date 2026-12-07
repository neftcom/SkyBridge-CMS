#!/usr/bin/env python3
"""Execute the actual PHP-generated order clauses against SQLite fixtures."""
import json
from pathlib import Path
import sqlite3
import subprocess

root = Path(__file__).resolve().parents[1]
db = sqlite3.connect(":memory:")
db.executescript("""
CREATE TABLE core_content_entries(entry_id TEXT PRIMARY KEY,type_key TEXT,title TEXT,
    position INTEGER,publish_at INTEGER,created_at INTEGER,state TEXT);
CREATE TABLE core_content_fields(type_key TEXT,field_key TEXT,field_type TEXT,
    public INTEGER,archived INTEGER,parameter_key TEXT,PRIMARY KEY(type_key,field_key));
CREATE TABLE core_content_values(type_key TEXT,entry_id TEXT,field_key TEXT,order_key TEXT,
    PRIMARY KEY(type_key,entry_id,field_key));
CREATE TABLE core_content_translations(entry_id TEXT,locale TEXT,title TEXT,
    PRIMARY KEY(entry_id,locale));
""")
ids = {k: "c-" + k * 32 for k in "abcdef"}
db.executemany("INSERT INTO core_content_entries VALUES(?,?,?,?,?,?,?)", [
    (ids["a"],"event","Zeta",3,10,10,"published"),
    (ids["b"],"event","Beta",2,20,20,"published"),
    (ids["c"],"event","Gamma",1,30,30,"published"),
    (ids["d"],"private","Delta",4,40,40,"published"),
    (ids["e"],"other","Epsilon",5,50,50,"published"),
    (ids["f"],"event","Draft",0,60,60,"draft"),
])
shared="p-"+"a"*32
db.executemany("INSERT INTO core_content_fields VALUES(?,?,?,?,?,?)", [
    ("event","date","date",1,0,shared),("private","date","date",0,0,shared),("other","date","number",1,0,"p-"+"b"*32)])
db.executemany("INSERT INTO core_content_values VALUES(?,?,?,?)", [
    ("event",ids["a"],"date","2027-01-03"),("event",ids["b"],"date","2027-01-01"),
    ("private",ids["d"],"date","2026-01-01"),("other",ids["e"],"date","00001"),
    ("event",ids["f"],"date","2026-01-01")])
db.execute("INSERT INTO core_content_translations VALUES(?,?,?)",(ids["a"],"de","Alpha"))
n=0
def check(config, expected, field=None, localized=False, limit=20, offset=0):
    global n
    result = subprocess.run(["php","-d","error_reporting=-1","-r",
        'require $argv[1];$r=json_decode($argv[2],true,32,JSON_THROW_ON_ERROR);'
        'echo json_encode(cms_content_order_clause($r[0],$r[1],$r[2]),JSON_THROW_ON_ERROR);',
        str(root/"system/core/content-order.php"),json.dumps([config,localized,field])],
        check=True,capture_output=True,text=True)
    assert not result.stderr,result.stderr
    clause,params=json.loads(result.stdout)
    join=" LEFT JOIN core_content_translations tr ON tr.entry_id=e.entry_id AND tr.locale=?" if localized else ""
    rows=db.execute("SELECT e.entry_id FROM core_content_entries e"+join+
        " WHERE e.state=? ORDER BY "+clause+" LIMIT ? OFFSET ?",
        (["de"] if localized else [])+["published"]+params+[limit,offset]).fetchall()
    assert [r[0] for r in rows]==[ids[k] for k in expected],(config,rows,expected)
    n+=1

field={"public":1,"archived":0,"field_type":"date"}
asc={"order":"field_asc","sort_field":"date"}
desc=dict(asc,order="field_desc")
check(asc,"baedc",field)
check(desc,"abedc",field)
check(dict(asc,pin=ids["c"]),"cbaed",field)
check(dict(asc,pin=ids["f"]),"baedc",field)
check(dict(asc,pin=ids["a"]),"be",field,limit=2,offset=1)
check(asc,"edcba",dict(field,public=0))
check(asc,"edcba",dict(field,archived=1))
check({"order":"title"},"abdec",localized=True)
check({"order":"position"},"cbade")
check({"order":"title","pin":ids["e"]+"\n"+ids["b"]+"\n"+ids["f"]+"\n"+ids["e"]},"ebadc",localized=True)
# Same parameter, a different local name in another public type.
db.execute("INSERT INTO core_content_fields VALUES(?,?,?,?,?,?)",("other","day","date",1,0,shared))
db.execute("INSERT INTO core_content_values VALUES(?,?,?,?)",("other",ids["e"],"day","2027-01-02"))
check({"order":"field_asc","sort_field":"@"+shared},"beadc",field)
check({"order":"field_desc","sort_field":"@"+shared},"aebdc",field)
db.execute("UPDATE core_content_fields SET public=0 WHERE type_key='other' AND field_key='day'")
check({"order":"field_asc","sort_field":"@"+shared},"baedc",field)
db.execute("UPDATE core_content_fields SET public=0 WHERE type_key='event'")
check(asc,"edcba",field)
print(f"PASS: {n} SQLite order, visibility, pin, locale and pagination checks ({sqlite3.sqlite_version}).")
