#!/usr/bin/env python3
"""One-time code-only upgrade of a legacy single-host installation with a dedicated PHP-FPM unit."""
import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import shutil
import sqlite3
import stat
import subprocess
import sys
import tempfile
import zipfile


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def verify(path, expected):
    if not re.fullmatch('[a-f0-9]{64}', expected) or digest(path) != expected:
        raise ValueError(f'SHA-256 differs: {path.name}')


def members(archive):
    result = {}
    for info in archive.infolist():
        name = info.filename
        if (any(p in ('', '.', '..') for p in name.split('/')) or '\\' in name or name in result
                or stat.S_ISLNK(info.external_attr >> 16)):
            raise ValueError(f'Invalid archive member: {name}')
        with archive.open(info) as stream:
            result[name] = hashlib.file_digest(stream, 'sha256').hexdigest()
    return result


def inode(path):
    if path.is_symlink():
        raise ValueError(f'Unexpected symlink: {path}')
    return path.lstat().st_ino if path.exists() else None


def code_state(site, roots):
    seen = {}
    def visit(path):
        st = path.lstat()
        seen[path.relative_to(site)] = (st.st_dev, st.st_ino, st.st_mode, st.st_uid,
                                        st.st_gid, st.st_size, st.st_ctime_ns)
        if stat.S_ISDIR(st.st_mode):
            for child in path.iterdir():
                visit(child)
        elif not (stat.S_ISREG(st.st_mode) or stat.S_ISLNK(st.st_mode)):
            raise ValueError(f'Special file in application code: {path}')
    for root in roots:
        if inode(site/root) is not None:
            visit(site/root)
    return seen


def as_owner(db):
    st = db.stat()
    if os.geteuid() == 0:
        if st.st_uid == 0:
            raise ValueError('Database must belong to the unprivileged site account')
        return dict(user=st.st_uid, group=st.st_gid, extra_groups=[])
    if st.st_uid != os.geteuid():
        raise ValueError('Cannot run checks as the database owner')
    return {}


def check_plan(php, site, owner):
    response = subprocess.check_output([php, site/'system/cli/database-update.php', 'plan'],
                                      cwd=site, env={**os.environ, 'SKYBRIDGE_MAINTENANCE_DIR': ''}, **owner)
    plan = json.loads(response)
    if plan['from'] != 38 or plan['target'] != 38 or plan['changed']:
        raise ValueError('Database or module migrations required; code-only switch stopped')


def checkpoint(site, stage, db, owner):
    core = stage/'data/private/core'
    core.mkdir(parents=True)
    (stage/'data').chmod(0o755)
    (stage/'data/private').chmod(0o711)
    core.chmod(0o700)
    if os.geteuid() == 0:
        os.chown(core, db.stat().st_uid, db.stat().st_gid)
    # copy2 preserves permission bits but leaves a new file owned by the deployer.
    # The PHP user must be able to read a private (0600) layout on the rehearsal site.
    with (stage/'data/layout.json').open('xb') as layout:
        os.fchmod(layout.fileno(), 0o600)
        if os.geteuid() == 0:
            os.fchown(layout.fileno(), db.stat().st_uid, db.stat().st_gid)
        subprocess.run(['cat', '--', site/'data/layout.json'], check=True, stdout=layout, **owner)
    # The SQLite backup API reads a consistent snapshot, including committed WAL pages.
    subprocess.run([sys.executable, '-I', '-c', """
import pathlib, sqlite3, sys
source = sqlite3.connect(pathlib.Path(sys.argv[1]).as_uri()+'?mode=ro', uri=True)
dest = sqlite3.connect(sys.argv[2])
source.backup(dest)
assert dest.execute('PRAGMA integrity_check').fetchall() == [('ok',)]
assert not dest.execute('PRAGMA foreign_key_check').fetchall()
dest.close()
source.close()
""", db, core/'site.sqlite3'], check=True, umask=0o077, **owner)


def sync_dir(path):
    fd = os.open(path, os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def switch(site, stage, entries, use_new, exchange):
    for name, old, new in (entries if use_new else reversed(entries)):
        live, standby = site/name, stage/name
        expected = (old, new) if use_new else (new, old)
        actual = (inode(live), inode(standby))
        if actual == expected[::-1]:
            continue
        if actual != expected:
            raise ValueError(f'Unexpected identity during switch: {name}')
        if actual[0] is None:
            standby.rename(live)
        elif actual[1] is None:
            live.rename(standby)
        else:
            exchange(live, standby)
    sync_dir(site)
    sync_dir(stage)


def run(args):
    site = args.site
    if site.resolve(strict=True) != site or not re.fullmatch(r'[A-Za-z0-9_.@-]+\.service', args.service):
        raise ValueError('Use the canonical site directory and a dedicated systemd service')
    state = site.parent/('.managed-update-' + site.name)
    state.mkdir(mode=0o700, exist_ok=True)
    if state.resolve() != state or state.stat().st_uid != os.geteuid() or state.stat().st_mode & 0o077:
        raise ValueError('Private update state has unexpected owner or permissions')
    control = (state/'control.lock').open('a+b')
    fcntl.flock(control, fcntl.LOCK_EX | fcntl.LOCK_NB)
    db = site/'data/private/core/site.sqlite3'
    if db.resolve(strict=True) != db or db.stat().st_mode & 0o077:
        raise ValueError('Unprotected or linked database')
    owner = as_owner(db)
    def unit(action):
        subprocess.run(['systemctl', action, args.service], check=True)

    # Reuse the same conflict review, overlay and renameat2 implementation shipped in the trusted target.
    # Recovery also works after a successful cleanup of install/: the verified payload stays private.
    payload = state/'release.zip'
    if not payload.exists() or digest(payload) != args.target_sha:
        src = site/'install/release.zip'
        with tempfile.NamedTemporaryFile(dir=state, delete=False) as copy, src.open('rb') as stream:
            shutil.copyfileobj(stream, copy)
        temp = Path(copy.name)
        try:
            verify(temp, args.target_sha)
            temp.replace(payload)
        finally:
            temp.unlink(missing_ok=True)
    verify(payload, args.target_sha)
    helper = state/'worker.py'
    with zipfile.ZipFile(payload) as z:
        helper.write_bytes(z.read('system/cli/site-maintenance.py'))
        target = members(z)
    # This bootstrap was reviewed against this worker's API; never interpret an arbitrary archive as root.
    verify(helper, '27d776ce6aec135f9c509550ecf81b4faf72d5e8b452778fb96eabd79f9f99ee')
    worker = runpy.run_path(str(helper))
    journal = state/'pending.json'
    if journal.exists():
        job = json.loads(journal.read_text())
        if job['site'] != str(site) or job['unit'] != args.service:
            raise ValueError('Pending operation belongs to a different deployment')
        unit('stop')
        switch(site, Path(job['stage']), job['entries'], False, worker['exchange'])
        unit('start')
        journal.unlink()
        sync_dir(state)
        print('Previous operation rolled back. Run the same command again to update.')
        return
    verify(args.original, args.original_sha)
    with zipfile.ZipFile(args.original) as z:
        old = members(z)
    data = lambda table: {k: v for k, v in table.items() if k.startswith('data/')}
    if data(old) != data(target):
        raise ValueError('This transition changes the storage layout or shipped data files')
    def code(table):
        return {k:v for k,v in table.items() if not k.startswith(('data/', 'install/'))}
    old, target = code(old), code(target)
    changed = {k for k in old.keys() | target.keys() if old.get(k) != target.get(k)}
    roots = sorted({k.split('/')[0] for k in changed})
    if not roots or 'system' not in roots or any(k in {'data','install','.git','.well-known'} for k in roots):
        raise ValueError('Unexpected code update inventory')
    completed = state/'complete.json'
    if completed.exists() and json.loads(completed.read_text()).get('target') == args.target_sha:
        check_plan(args.php, site, owner)
        print('Already updated. Database and module checks passed.')
        return
    conflicts = worker['review_package'](site, old, target)['conflict']
    if conflicts:
        raise ValueError('Local code conflicts: '+', '.join(conflicts))
    unit('is-active')
    stage = Path(tempfile.mkdtemp(prefix='.cms-code-', dir=site.parent))
    # Only the private DB copy needs to be readable by the PHP user.
    stage.chmod(0o711)
    try:
        initial = code_state(site, roots)
        for name in sorted({k.split('/')[0] for k in old.keys() | target.keys()}):
            live = site/name
            if inode(live) is not None:
                subprocess.run(['cp', '-a', '--reflink=auto', '--', live, stage/name], check=True)
        for k in changed:
            if (stage/k).resolve() != stage/k:
                raise ValueError(f'Linked code path: {k}')
        worker['overlay'](stage, payload, old, target)
        for k in changed:
            path = stage/k
            if (digest(path) if path.is_file() else None) != target.get(k):
                raise ValueError(f'Candidate mismatch: {k}')
        # Stage must contain the entire new package, including dependencies used for DB verification.
        for k in target:
            if not (stage/k).is_file() or (stage/k).resolve() != stage/k:
                raise ValueError(f'Missing or linked candidate file: {k}')
        checkpoint(site, stage, db, owner)
        check_plan(args.php, stage, owner)
        print('Backup verified; target code on the DB copy: schema 38, no migrations pending.', flush=True)
        entries = [(name, inode(site/name), inode(stage/name)) for name in roots]
        job = {'site': str(site), 'unit': args.service, 'stage': str(stage), 'entries': entries,
               'target': args.target_sha}
        worker['save'](state, 'pending', job)
    except BaseException:
        if not journal.exists():
            shutil.rmtree(stage)
        raise
    try:
        unit('stop')
        if code_state(site, roots) != initial:
            raise ValueError('Live code changed during preparation, retry after reviewing the changes')
        switch(site, stage, entries, True, worker['exchange'])
        check_plan(args.php, site, owner)
        unit('start')
        unit('is-active')
    except BaseException:
        unit('stop')
        switch(site, stage, entries, False, worker['exchange'])
        unit('start')
        journal.unlink()
        sync_dir(state)
        raise
    # Keep both the previous code and independent SQLite snapshot outside the site.
    journal.replace(completed)
    sync_dir(state)
    stage.chmod(0o700)
    print(f'UPDATED. Schema 38. Backup and previous code: {stage}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--site', type=Path, required=True)
    parser.add_argument('--service', required=True)
    parser.add_argument('--php', required=True)
    parser.add_argument('--original', type=Path, required=True)
    parser.add_argument('--original-sha', required=True)
    parser.add_argument('--target-sha', required=True)
    try:
        run(parser.parse_args())
    except (OSError, ValueError, RuntimeError, subprocess.SubprocessError, sqlite3.Error) as exc:
        sys.exit(f'Update stopped: {exc}')
