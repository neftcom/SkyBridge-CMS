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

# A protected deployment performs the handoff as its owner, then PHP deletes as the site account.
if os.geteuid() == 0:
    import io
    import json
    import shutil
    import zipfile
    with tempfile.TemporaryDirectory() as temp:
        top = Path(temp)
        top.chmod(0o711)
        site = top/'site'
        db = site/'data/private/core/site.sqlite3'
        db.parent.mkdir(parents=True)
        db.touch(mode=0o600)
        os.chown(db, uid, gid)
        install = site/'install'
        install.mkdir(mode=0o755)
        dl = top
        name = 'SkyBridge-CMS-schema38-folder.zip'
        payload = io.BytesIO()
        with zipfile.ZipFile(payload, 'w') as archive:
            archive.writestr('VERSION', '0.1b.9-dev')
        with zipfile.ZipFile(dl/name, 'w') as archive:
            for file in ('.htaccess', 'index.php', 'folder.php'):
                archive.write(root/'install'/file, file)
            archive.writestr('release.json', '{}')
            archive.writestr('release.zip', payload.getvalue())
        with zipfile.ZipFile(dl/name) as archive:
            archive.extractall(install)
        state = top/'state'
        state.mkdir(mode=0o700)
        (state/'folder-job.json').write_text(json.dumps({'phase':'done','package':helper['digest'](install/'release.json')}))
        (state/'update.json').write_text('{"phase":"accepted"}')
        spool = top/'.cms-cleanup-site'
        sums = {name:helper['digest'](dl/name)}
        def prepare():
            return helper['offer_completed_cleanup'](site,[state],lambda n:dl/n,sums)
        (install/'extra').touch()
        assert not prepare() and (install/'extra').is_file()
        (install/'extra').unlink()
        assert prepare() and not install.exists() and (spool/'pending').stat().st_uid == uid
        # The fixture account may not traverse the repository checkout.
        for n in ('admin-release.php','install-cleanup.php','site-maintenance.php'):
            shutil.copyfile(root/'system'/n,top/n)
        (top/'locks').mkdir(mode=0o700)
        os.chown(top/'locks',uid,gid)
        php = """
require $argv[1].'/admin-release.php';require $argv[1].'/site-maintenance.php';
function sps_private_area($n) {return $GLOBALS['argv'][1].'/locks';}
function sps_storage_lock($file,$a,$b,$c) {$f=fopen($file,'c');if (!flock($f,LOCK_EX|LOCK_NB))exit(4);return $f;}
$site=$argv[1].'/site';$t=sps_install_cleanup_target($site);
if ($t['kind']!=='managed'||is_writable($site))exit(1);
sps_install_cleanup($site,$t['token']);if (sps_install_cleanup_target($site)!==null)exit(2);
"""
        subprocess.run(['php','-r',php,top],check=True,cwd=top,user=uid,group=gid,extra_groups=[])
        assert not any((spool/'pending').iterdir()) and db.exists()
    print('PASS: protected directory handoff and cleanup by the unprivileged PHP account')
