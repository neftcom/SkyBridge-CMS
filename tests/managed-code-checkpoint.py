#!/usr/bin/env python3
"""Verify that the PHP account can open a private layout and the SQLite rehearsal copy."""
import os
from pathlib import Path
import pwd
import runpy
import sqlite3
import subprocess
import sys
import tempfile

root = Path(__file__).resolve().parents[1]
helper = runpy.run_path(str(root/'docs/tools/managed-code-update.py'))
# A source and target can have different engine versions on the same DB schema.
folder_name = helper['folder_name']
assert folder_name(2026120106, '0.1b.9-dev') == 'SkyBridge-CMS-0.1b.9-dev.2026120106-folder.zip'
assert folder_name(2026120107, '0.1b.10-dev') == 'SkyBridge-CMS-0.1b.10-dev.2026120107-folder.zip'
assert folder_name(None, None) == 'SkyBridge-CMS-schema38-folder.zip'
uid, gid = os.geteuid(), os.getegid()
if uid == 0:
    target = pwd.getpwnam('nobody')
    uid, gid = target.pw_uid, target.pw_gid
with tempfile.TemporaryDirectory() as temp:
    top = Path(temp)
    top.chmod(0o711)
    site, stage = top/'site', top/'stage'
    stage.mkdir(mode=0o711)
    core = site/'data/private/core'
    core.mkdir(parents=True)
    for directory in (site, site/'data', site/'data/private'):
        directory.chmod(0o711)
    core.chmod(0o700)
    layout = site/'data/layout.json'
    layout.write_bytes(b'{"schema":"sps.storage","version":2}')
    db = core/'site.sqlite3'
    with sqlite3.connect(db) as connection:
        connection.execute('PRAGMA user_version=38')
    for path in (db, layout):
        path.chmod(0o600)
    if os.geteuid() == 0:
        for path in (core, layout, db):
            os.chown(path, uid, gid)
    owner = helper['as_owner'](db)
    helper['checkpoint'](site, stage, db, owner)
    for path in (stage/'data/layout.json', stage/'data/private/core/site.sqlite3'):
        assert path.stat().st_uid == uid and path.stat().st_mode & 0o777 == 0o600
    subprocess.run([sys.executable, '-I', '-c', """
import json,sqlite3
assert json.load(open('data/layout.json'))['version']==2
assert sqlite3.connect('file:data/private/core/site.sqlite3?mode=ro',uri=True).execute('PRAGMA user_version').fetchone()==(38,)
"""], cwd=stage, check=True, **owner)
print('PASS: layout and database are private and readable by the rehearsal account')
