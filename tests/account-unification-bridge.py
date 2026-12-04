#!/usr/bin/env python3
"""Run the real account lifecycle on a disposable SQLite database via a test-only PHP bridge."""
import json
from pathlib import Path
import re
import sqlite3
import subprocess

ROOT = Path(__file__).resolve().parents[1]
CORE = ROOT / 'system/core'
db = sqlite3.connect(':memory:', isolation_level=None)
db.row_factory = sqlite3.Row
db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
source = (CORE / 'db-migrations.php').read_text()
files = re.findall(r"'([^']+\.sql)'", re.search(r'function cms_core_base_sql\(\): array\s*\{\s*\$files=\[(.*?)\];', source, re.S)[1])
for name in files:
    db.executescript((CORE/name).read_text())
cmd = ['php', '-d', 'error_reporting=-1', str(ROOT/'tests/account-unification.php'), '--bridge']
with subprocess.Popen(cmd, stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) as p:
    result = None
    for line in p.stdout:
        if line.startswith('PASS:'):
            result = line.strip()
            break
        message = json.loads(line)
        try:
            if 'transaction' in message:
                sql = message['transaction']
                assert sql in ('BEGIN','COMMIT','ROLLBACK')
                db.execute(sql)
                reply = {'rows':[]}
            else:
                cursor = db.execute(message['sql'], message['args'])
                reply = {'rows':[dict(row) for row in cursor], 'changed':max(cursor.rowcount,0)}
        except sqlite3.Error as exc:
            reply = {'error':str(exc)}
        p.stdin.write(json.dumps(reply)+'\n');p.stdin.flush()
    p.stdin.close()
    err = p.stderr.read()
    assert p.wait() == 0 and not err, err
    assert result and not db.in_transaction
    assert db.execute('PRAGMA foreign_key_check').fetchall()==[]
    print(result, 'SQLite', sqlite3.sqlite_version)
