#!/usr/bin/env python3
"""Run the real account lifecycle on a disposable SQLite database via a test-only PHP bridge."""
import json
import base64
import sys
from pathlib import Path
import re
import sqlite3
import subprocess

ROOT = Path(__file__).resolve().parents[1]
CORE = ROOT / 'system/core'
db = sqlite3.connect(':memory:', isolation_level=None)
db.row_factory = sqlite3.Row
db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
test = sys.argv[1] if len(sys.argv)>1 else 'account-unification.php'
assert test in ('account-unification.php','workspaces.php','project-groups-service.php','operation-journal.php','membership-transitions.php','access-principals.php','workspace-tree.php','file-records.php','account-challenges.php','revision-records.php','history-store.php','discovery-query.php','catalog-batch.php','chat-history-query.php','workspace-batch.php','media-batch.php','file-record-batch.php','project-role-batch.php','acl-relation-delta.php','core-batch-unification.php','history-unified-storage.php','translation-unified-storage.php','current-document-storage.php','file-payload-unification.php','scoped-role-unification.php','group-unification.php','media-record-unification.php','backup-media-unification.php','sitemap-state.php','presentation-extension.php','digest-scan-worker.php','digest-scaled-queue.php','text-library-model.php','database-smoke.php','payments-model.php','chat-job-receipts.php','document-import.php','document-vision.php','document-vision-import.php','document-prepare-job.php','document-prepare-control.php','document-inspect-job.php','document-vision-attempt.php')
if test == 'payments-model.php':
    db.executescript('CREATE TABLE core_accounts(id INTEGER PRIMARY KEY) STRICT; CREATE TABLE core_records(revision INTEGER NOT NULL) STRICT;')
    db.executescript((ROOT/'modules/payments/schema.sql').read_text())
elif test == 'chat-job-receipts.php':
    # The fixture itself creates its minimal schema.
    pass
elif test in ('membership-transitions.php','access-principals.php','workspace-tree.php','file-records.php'):
    db.executescript((ROOT/'tests'/Path(test).with_suffix('.sql')).read_text())
    if test=='file-records.php':
        db.executescript((CORE/'workspaces.sql').read_text())
else:
    source = (CORE / 'db-migrations.php').read_text()
    files = re.findall(r"'([^']+\.sql)'", re.search(r'function cms_core_base_sql\(\): array\s*\{\s*\$files=\[(.*?)\];', source, re.S)[1])
    for name in files:
        db.executescript((CORE/name).read_text())
if test in ('chat-history-query.php','core-batch-unification.php'):
    db.executescript((ROOT/'modules/ai-chat/schema.sql').read_text())
cmd = ['php', '-d', 'error_reporting=-1', str(ROOT/'tests'/test), '--bridge']
if test in ('document-import.php','document-vision-import.php') and sys.argv[2:] == ['--preview-only']:
    cmd.append('--preview-only')
else:
    assert not sys.argv[2:], 'Unexpected fixture arguments'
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
                args = [base64.b64decode(v['blob'], validate=True) if isinstance(v,dict) and 'blob' in v else v for v in message['args']]
                sql=message['sql']
                # PDO::exec accepts compound statements. Execute each one
                # without executescript's implicit commit, retaining rollback.
                parts=[];pending=''
                for ch in sql:
                    pending+=ch
                    if ch==';' and sqlite3.complete_statement(pending):
                        parts.append(pending);pending=''
                if pending.strip(): parts.append(pending)
                if len(parts)>1:
                    assert not args
                    for stmt in parts: cursor=db.execute(stmt)
                else: cursor=db.execute(sql,args)
                reply = {'rows':[{k:({'blob':base64.b64encode(v).decode('ascii')} if isinstance(v,bytes) else v) for k,v in dict(row).items()} for row in cursor], 'changed':max(cursor.rowcount,0)}
        except sqlite3.Error as exc:
            reply = {'error':str(exc)}
        p.stdin.write(json.dumps(reply)+'\n');p.stdin.flush()
    p.stdin.close()
    err = p.stderr.read()
    assert p.wait() == 0 and not err, err
    assert result and not db.in_transaction
    assert db.execute('PRAGMA foreign_key_check').fetchall()==[]
    print(result, 'SQLite', sqlite3.sqlite_version)
