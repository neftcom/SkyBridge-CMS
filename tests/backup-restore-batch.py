#!/usr/bin/env python3
"""Independent SQLite checks of the bounded restore relations and ACL proof sets."""
import sqlite3


def run():
    db = sqlite3.connect(':memory:')
    db.execute('PRAGMA foreign_keys=ON')
    db.execute('PRAGMA trusted_schema=OFF')
    db.executescript('''
        CREATE TABLE fixture_batch(a TEXT NOT NULL,b INTEGER NOT NULL,data BLOB NOT NULL,
            PRIMARY KEY(a,b)) STRICT, WITHOUT ROWID;
        CREATE TABLE core_accounts(id INTEGER PRIMARY KEY,login TEXT,email TEXT,created_at INTEGER);
        CREATE TABLE core_group_records(kind TEXT NOT NULL,group_id TEXT NOT NULL,title TEXT,revision INTEGER,
            site_group_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='site' THEN group_id END) STORED UNIQUE,
            project_group_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='project' THEN group_id END) STORED UNIQUE,
            PRIMARY KEY(kind,group_id)) STRICT, WITHOUT ROWID;
        CREATE TABLE fixture_acl(id INTEGER PRIMARY KEY,principal TEXT,site_group_id TEXT,
            account_id INTEGER GENERATED ALWAYS AS (CAST(principal AS INTEGER)) STORED REFERENCES core_accounts(id),
            FOREIGN KEY(site_group_id) REFERENCES core_group_records(site_group_id));
        INSERT INTO core_accounts VALUES(1,'alice','alice@example.test',10),(2,'bob','bob@example.test',11);
        INSERT INTO core_group_records(kind,group_id,title,revision) VALUES('site','same','Site',2),('project','same','Project',3);
        INSERT INTO fixture_acl(id,principal,site_group_id) VALUES(7,'1','same'),(8,'2','same');
    ''')
    rows = [('same', i, b'\x00\xff' + str(i).encode()) for i in range(130)]
    for start in range(0, len(rows), 64):
        batch = rows[start:start+64]
        db.execute('INSERT INTO fixture_batch(a,b,data) VALUES '+','.join(['(?,?,?)']*len(batch)),
                   [v for row in batch for v in row])
    wanted = [(0,'same',0),(1,'same',129),(2,'same',999),(3,'same',0)]
    sql = '''WITH wanted(slot,k0,k1) AS (VALUES '''+','.join(['(?,?,?)']*len(wanted))+''')
        SELECT w.slot,t.a IS NOT NULL,t.a,t.b,t.data,typeof(t.a),typeof(t.b),typeof(t.data)
        FROM wanted w LEFT JOIN fixture_batch t ON t.a IS w.k0 AND t.b IS w.k1'''
    params = [v for row in wanted for v in row]
    actual = sorted(db.execute(sql,params))
    assert actual[0] == (0,1,*rows[0],'text','integer','blob')
    assert actual[1] == (1,1,*rows[129],'text','integer','blob')
    assert actual[2] == (2,0,None,None,None,'null','null','null')
    assert actual[3][1:] == actual[0][1:]
    assert any('PRIMARY KEY' in row[3] for row in db.execute('EXPLAIN QUERY PLAN '+sql,params))
    db.commit()
    db.execute('BEGIN')
    db.execute('CREATE TEMP TABLE "restore_acl_keys_0" AS SELECT "id" FROM fixture_acl WHERE 0')
    db.execute('CREATE UNIQUE INDEX temp."restore_acl_keys_0_pk" ON "restore_acl_keys_0"("id")')
    db.execute('INSERT INTO temp."restore_acl_keys_0" VALUES(7)')
    scope = '(t."id") IN (SELECT "id" FROM temp."restore_acl_keys_0")'
    query = 'SELECT DISTINCT t.account_id AS id FROM fixture_acl t WHERE ('+scope+') AND t.account_id IS NOT NULL'
    assert db.execute(query).fetchall() == [(1,)]
    assert any('SEARCH t' in row[3] for row in db.execute('EXPLAIN QUERY PLAN '+query))
    assert db.execute('PRAGMA foreign_key_list(fixture_acl)').fetchall()
    assert db.execute('SELECT DISTINCT t.site_group_id FROM fixture_acl t WHERE '+scope).fetchall() == [('same',)]
    group_sql = '''WITH wanted(slot,kind,group_id) AS (VALUES (?,?,?),(?,?,?),(?,?,?))
        SELECT w.slot,t.kind,t.group_id,t.title,t.revision FROM wanted w JOIN core_group_records t
        ON t.kind IS w.kind AND t.group_id IS w.group_id'''
    assert sorted(db.execute(group_sql,(0,'site','same',1,'project','same',2,'chat','same'))) == [(0,'site','same','Site',2),(1,'project','same','Project',3)]
    for table in ('restore_acl_expected','restore_acl_supplied'):
        db.execute(f'CREATE TEMP TABLE {table}(source TEXT,target TEXT,key_json TEXT,identity TEXT,PRIMARY KEY(source,target,key_json,identity)) WITHOUT ROWID')
    proof = ('fixture_acl','core_accounts','{"id":1}','correct')
    db.execute('INSERT INTO restore_acl_expected VALUES(?,?,?,?)',proof)
    def difference():
        return any(db.execute(f'SELECT 1 FROM (SELECT * FROM temp.{a} EXCEPT SELECT * FROM temp.{b}) LIMIT 1').fetchone()
                   for a,b in [('restore_acl_expected','restore_acl_supplied'),('restore_acl_supplied','restore_acl_expected')])
    assert difference()
    db.execute('INSERT INTO restore_acl_supplied VALUES(?,?,?,?)',(*proof[:3],'changed'))
    assert difference()
    db.execute('DELETE FROM restore_acl_supplied')
    db.execute('INSERT INTO restore_acl_supplied VALUES(?,?,?,?)',proof)
    assert not difference()
    db.execute('INSERT INTO restore_acl_supplied VALUES(?,?,?,?)',('fixture_acl','core_accounts','{"id":2}','extra'))
    assert difference()
    db.rollback()
    assert not db.execute("SELECT 1 FROM sqlite_temp_schema WHERE name LIKE 'restore_acl_%'").fetchall()
    assert db.execute('SELECT count(*) FROM fixture_batch').fetchone() == (130,)
    assert db.execute('PRAGMA foreign_key_check').fetchall() == []
    print('PASS: SQLite '+sqlite3.sqlite_version+' bounded BLOB lookup, indexed ACL selection, typed group identity, proof-set mismatch and rollback')


if __name__ == '__main__':
    run()
