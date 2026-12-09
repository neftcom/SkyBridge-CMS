#!/usr/bin/env python3
"""Upgrade code on a protected single-host site with a dedicated PHP-FPM unit."""
import argparse
from contextlib import ExitStack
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

IDENTITY = runpy.run_path(str(Path(__file__).resolve().parents[2]/'system/cli/update-agent-contract.py'))


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def verify(path, expected):
    if not re.fullmatch('[a-f0-9]{64}', expected) or digest(path) != expected:
        raise ValueError(f'SHA-256 differs: {path.name}')


# Operator-reviewed worker bytes only. Keep the historical pin for older
# qualified packages; the current worker adds build identity to flat offers.
REVIEWED_WORKER_SHA256 = frozenset({
    '27d776ce6aec135f9c509550ecf81b4faf72d5e8b452778fb96eabd79f9f99ee',
    'ee422a56e3afe2cabf81def51e90b01429ef7d6e4233fd8400b4d6da26c3a0bf',
})


def verify_worker(path):
    if digest(path) not in REVIEWED_WORKER_SHA256:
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


def runtime_inventory(table):
    # Folder packages carry temporary migration files at update/ in the
    # inner ZIP. They are never permanent installed runtime members.
    return {k: v for k, v in table.items() if not k.startswith('update/')}


def code_inventories(old, target):
    def prefix(table, name):
        return {k: v for k, v in table.items() if k.startswith(name)}
    if prefix(old, 'data/') != prefix(target, 'data/'):
        raise ValueError('This transition changes the storage layout or shipped data files')
    if prefix(old, 'update/') != prefix(target, 'update/'):
        raise ValueError('Migration inventory changed; use the verified folder migration path')
    def code(table):
        return {k: v for k, v in runtime_inventory(table).items()
                if not k.startswith(('data/', 'install/'))}
    return code(old), code(target)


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
    if plan['from'] != plan['target'] or plan['changed']:
        raise ValueError('Database or module migrations required; code-only switch stopped')
    return plan['target']


def profile_action(php, site, owner, mode, request):
    helper = Path(__file__).with_name('managed-block-selection.php').read_text(encoding='utf-8')
    if not helper.startswith('<?php\n'):
        raise ValueError('Invalid operator profile helper')
    # Pass fixed reviewed code to the unprivileged PHP process.
    response = subprocess.check_output(
        [php, '-r', helper.removeprefix('<?php\n') + '\ncms_managed_profile_cli($argv);',
         '--', str(site), mode], input=json.dumps(request), text=True, cwd=site,
        env={**os.environ, 'SKYBRIDGE_MAINTENANCE_DIR': ''}, **owner)
    return json.loads(response)


def preserve_snapshot(stage):
    snapshot = stage/'data/private/core/site.sqlite3'
    backup = stage/'before.sqlite3'
    with snapshot.open('rb') as src, os.fdopen(os.open(backup, os.O_CREAT|os.O_EXCL|os.O_WRONLY, 0o600), 'wb') as out:
        shutil.copyfileobj(src, out)
        out.flush()
        os.fsync(out.fileno())
    if digest(snapshot) != digest(backup):
        raise ValueError('Independent database snapshot differs')
    sync_dir(stage)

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
try:
    dest = sqlite3.connect(sys.argv[2])
    try:
        source.backup(dest)
        if dest.execute('PRAGMA integrity_check').fetchall() != [('ok',)]:
            raise RuntimeError('SQLite integrity check failed')
        if dest.execute('PRAGMA foreign_key_check').fetchall():
            raise RuntimeError('SQLite foreign key check failed')
    finally:
        dest.close()
finally:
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
    enable = getattr(args, 'enable_blocks', None) or []
    if enable and (not getattr(args, 'writers_paused', False) or not isinstance(enable, list)
                   or any(not isinstance(x, str) or not re.fullmatch('[a-z][a-z0-9]*(?:-[a-z0-9]+)*', x) for x in enable)
                   or len(enable) != len(set(enable))):
        raise ValueError('Explicit block IDs and paused external writers confirmation required')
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
    journal = state/'pending.json'
    if journal.exists() and json.loads(journal.read_text()).get('target') != args.target_sha:
        raise ValueError('A previous switch needs its original recovery command')
    payload = state/'release.zip'
    if not payload.exists() or digest(payload) != args.target_sha:
        src = getattr(args, 'payload', None) or site/'install/release.zip'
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
    verify_worker(helper)
    worker = runpy.run_path(str(helper))
    if journal.exists():
        job = json.loads(journal.read_text())
        if job['site'] != str(site) or job['unit'] != args.service:
            raise ValueError('Pending operation belongs to a different deployment')
        if job.get('profile') and not getattr(args, 'writers_paused', False):
            raise ValueError('Confirm external writers paused before profile recovery')
        if job.get('phase') == 'committed':
            # No rollback after the verified configuration may have become visible.
            check_plan(args.php, site, owner)
            unit('start')
            unit('is-active')
            journal.replace(state/'complete.json')
            sync_dir(state)
            Path(job['stage']).chmod(0o700)
            print('Committed update finalized.')
            return True
        unit('stop')
        if job.get('profile') and job.get('phase') == 'profile-applying':
            profile_action(args.php, site, owner, 'rollback', job['profile'])
        switch(site, Path(job['stage']), job['entries'], False, worker['exchange'])
        unit('start')
        journal.unlink()
        sync_dir(state)
        print('Previous operation rolled back. Run the same command again to update.')
        return False
    verify(args.original, args.original_sha)
    with zipfile.ZipFile(args.original) as z:
        old = members(z)
    old, target = code_inventories(old, target)
    changed = {k for k in old.keys() | target.keys() if old.get(k) != target.get(k)}
    roots = sorted({k.split('/')[0] for k in changed})
    if not roots and getattr(args,'release_revision',None):
        for name, checksum in target.items():
            path = site/name
            if path.resolve() != path or not path.is_file() or digest(path) != checksum:
                raise ValueError(f'Installed file differs from this build: {name}')
        check_plan(args.php, site, owner)
        print('Already updated. Database and module checks passed.')
        return
    if not roots or 'system' not in roots or any(k in {'data','install','.git','.well-known'} for k in roots):
        raise ValueError('Unexpected code update inventory')
    completed = state/'complete.json'
    if not getattr(args,'release_revision',None) and completed.exists() and json.loads(completed.read_text()).get('target') == args.target_sha:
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
        profile = None
        if enable:
            preserve_snapshot(stage)
            profile = profile_action(args.php, stage, owner, 'plan', {'enable': enable})
            if profile:
                print('Explicit block selection rehearsed: ' + ', '.join(enable), flush=True)
        schema = check_plan(args.php, stage, owner)
        print(f'Backup verified; target code on the DB copy: schema {schema}, no migrations pending.', flush=True)
        entries = [(name, inode(site/name), inode(stage/name)) for name in roots]
        job = {'site': str(site), 'unit': args.service, 'stage': str(stage), 'entries': entries,
               'target': args.target_sha}
        if profile:
            job.update(profile=profile, phase='prepared')
        worker['save'](state, 'pending', job)
    except BaseException:
        if not journal.exists():
            shutil.rmtree(stage)
        raise
    try:
        unit('stop')
        if code_state(site, roots) != initial:
            raise ValueError('Live code changed during preparation, retry after reviewing the changes')
        if profile:
            profile_action(args.php, site, owner, 'verify-before', profile)
        switch(site, stage, entries, True, worker['exchange'])
        if profile:
            job['phase'] = 'profile-applying'
            worker['save'](state, 'pending', job)
            profile_action(args.php, site, owner, 'apply', profile)
        check_plan(args.php, site, owner)
        if profile:
            # Commit before reopening. Interrupted post-commit start is
            # finalized, never reverted over new writes.
            job['phase'] = 'committed'
            worker['save'](state, 'pending', job)
        else:
            unit('start')
            unit('is-active')
    except BaseException:
        unit('stop')
        recorded = json.loads(journal.read_text())
        if recorded.get('phase') == 'committed':
            raise
        if recorded.get('profile') and recorded.get('phase') == 'profile-applying':
            profile_action(args.php, site, owner, 'rollback', recorded['profile'])
        switch(site, stage, entries, False, worker['exchange'])
        unit('start')
        journal.unlink()
        sync_dir(state)
        raise
    if profile:
        unit('start')
        unit('is-active')
    # Keep both the previous code and independent SQLite snapshot outside the site.
    journal.replace(completed)
    sync_dir(state)
    stage.chmod(0o700)
    print(f'UPDATED. Schema {schema}. Backup and previous code: {stage}')



def folder_name(build, version):
    # The first development folder preceded numbered filenames.
    if build is None:
        return 'SkyBridge-CMS-schema38-folder.zip'
    if build == 2026120101:
        return 'SkyBridge-CMS-0.1b.9-dev-folder.zip'
    if not isinstance(version, str) or not re.fullmatch(r'[0-9][A-Za-z0-9.-]*', version):
        raise ValueError('Invalid engine version in distribution name')
    return f'SkyBridge-CMS-{version}.{build}-folder.zip'


# This operator-only tool also identifies already published source/rollback
# packages. The current runtime never reads the retired split file.
def installed_identity(site):
    path, old = site/'VERSION', site/'system/build-id.txt'
    if path.is_symlink() or old.is_symlink():
        raise ValueError('Linked release identifier')
    if not path.exists():
        if old.exists(): raise ValueError('Missing source version')
        return None, None
    return IDENTITY['archived_release_identity'](path.read_bytes(),old.read_bytes() if old.exists() else None,unnumbered=True)


def installed_build(site):
    return installed_identity(site)[1]


def archived_identity(archive, *, unnumbered=False):
    old='system/build-id.txt'
    return IDENTITY['archived_release_identity'](archive.read('VERSION'),archive.read(old) if old in archive.namelist() else None,unnumbered=unnumbered)


def folder_deployments(site, stack):
    dirs = []
    for path in (site.parent/('.skybridge-'+site.name), site/'data/private/folder-deployment'):
        if not (path/'deployment.json').exists():
            continue
        if path.resolve(strict=True) != path or path.stat().st_mode & 0o077:
            raise ValueError('Unexpected deployment state directory')
        def read(name):
            item = path/(name+'.json')
            if item.resolve() != item:
                raise ValueError('Linked deployment record')
            return json.loads(item.read_bytes()) if item.exists() else {}
        if read('deployment').get('site') != str(site):
            raise ValueError('Deployment belongs to another site')
        lock = path/'control.lock'
        if lock.resolve(strict=True) != lock or not lock.is_file():
            raise ValueError('Missing deployment lock')
        control = stack.enter_context(lock.open('rb'))
        fcntl.flock(control, fcntl.LOCK_EX | fcntl.LOCK_NB)
        if (read('update').get('phase') not in (None, 'accepted', 'rolled_back')
                or read('folder-job').get('phase') not in (None, 'done', 'reverted')
                or (path/'update-request.json').exists()):
            raise ValueError('Другое обновление уже подготовлено или выполняется. Откройте его в админке.')
        dirs.append(path)
    return dirs


def refresh_folder_baselines(dirs, archive, checksum, owner):
    # Keep writable state owned by the site account. The installed files and DB are already verified.
    if not dirs:
        return
    with zipfile.ZipFile(archive) as z:
        files = runtime_inventory(members(z))
    write = """
import json, os, pathlib, sys, tempfile
state = pathlib.Path(sys.argv[1])
files = json.load(sys.stdin)
entries = {'folder-baseline': {'files': files}}
if (state/'baseline.json').exists():
    entries['baseline'] = {'sha': sys.argv[2], 'files': files}
for name, record in entries.items():
    with tempfile.NamedTemporaryFile('w', dir=state, delete=False) as out:
        json.dump(record, out)
        out.flush()
        os.fsync(out.fileno())
    os.replace(out.name, state/(name+'.json'))
"""
    for path in dirs:
        subprocess.run([sys.executable,'-I','-c',write,path,checksum],
                       input=json.dumps(files), text=True, check=True, **owner)
        sync_dir(path)


def offer_completed_cleanup(site, dirs, fetch, sums):
    """Detach a verified completed launcher on a read-only host. PHP can purge only its private contents."""
    db = site/'data/private/core/site.sqlite3'
    if db.resolve(strict=True) != db or not db.is_file():
        raise ValueError('Unexpected database path')
    owner = db.stat().st_uid
    if os.geteuid() != 0 or owner == 0:
        return
    spool = site.parent/('.cms-cleanup-' + site.name)
    source = site/'install'
    if not source.exists() and not spool.exists():
        return
    def protected(path):
        st = path.lstat()
        return (path.resolve() == path and st.st_uid == 0 and not st.st_mode & 0o022)
    if not protected(site.parent) or not protected(site):
        return
    spool.mkdir(mode=0o711, exist_ok=True)
    if not protected(spool) or not spool.is_dir():
        raise ValueError('Unexpected cleanup directory')
    spool.chmod(0o711)
    pending = spool/'pending'
    ticket = spool/'receipt.json'
    if pending.exists():
        # The spool parent is controlled by root. The prior directory can be resumed after a restart.
        receipt = json.loads(ticket.read_bytes())
        st = pending.lstat()
        if not stat.S_ISDIR(st.st_mode) or [st.st_dev, st.st_ino] != receipt['identity']:
            raise ValueError('Unexpected cleanup directory identity')
        if any(pending.iterdir()):
            if st.st_uid == 0:
                pending.chmod(0o700)
                os.chown(pending, owner, -1)
            return True
        if not source.exists():
            return False
        pending.rmdir()
    if not source.is_dir() or not protected(source):
        return
    names = {p.name for p in source.iterdir()}
    normal = {'.htaccess','folder.php','index.php','release.json','release.zip'}
    if names - {'template.php','.unpack.lock'} != normal:
        return
    if any(not protected(source/n) or not stat.S_ISREG((source/n).lstat().st_mode) for n in names):
        return
    checksum = digest(source/'release.json')
    def completed(path):
        def read(name):
            item = path/(name+'.json')
            if not item.is_file() or item.resolve() != item:
                return {}
            return json.loads(item.read_bytes())
        job = read('folder-job')
        return (job.get('phase') == 'done' and job.get('package') == checksum
                and read('update').get('phase') == 'accepted' and not (path/'update-request.json').exists())
    if not any(completed(path) for path in dirs):
        return
    with zipfile.ZipFile(source/'release.zip') as archive:
        version, build = archived_identity(archive,unnumbered=True)
    name = folder_name(build, version)
    if name not in sums:
        return
    trusted = fetch(name)
    verify(trusted, sums[name])
    with zipfile.ZipFile(trusted) as archive:
        expected = members(archive)
    if '.unpack.lock' in names:
        expected['.unpack.lock'] = hashlib.sha256(b'').hexdigest()
    if set(expected) != names or any(digest(source/n) != sha for n,sha in expected.items()):
        return
    identity = source.stat()
    with tempfile.NamedTemporaryFile(dir=spool, mode='w', delete=False) as out:
        json.dump({'identity':[identity.st_dev, identity.st_ino],'files':expected}, out)
        out.flush()
        os.fchmod(out.fileno(),0o644)
        os.fsync(out.fileno())
    Path(out.name).replace(ticket)
    source.rename(pending)
    sync_dir(site)
    sync_dir(spool)
    pending.chmod(0o700)
    os.chown(pending, owner, -1)
    print('Проверенный комплект можно очистить кнопкой в разделе обновления сайта.')
    return True


def update_from_release(args):
    if not re.fullmatch('[a-f0-9]{40}',args.release_revision) or (not args.prepare_cleanup and not re.fullmatch('[a-f0-9]{64}',args.bundle_sha or '')):
        raise ValueError('Supply the full release commit and the folder ZIP SHA-256')
    site = args.site
    if site.resolve(strict=True) != site:
        raise ValueError('Use the canonical site directory')
    origin = 'https://raw.githubusercontent.com/neftcom/SkyBridge-CMS/'
    with tempfile.TemporaryDirectory(prefix='cms-release-') as tmp, ExitStack() as locks:
        folder = Path(tmp)
        def fetch(directory, name, optional=False):
            dest = folder/name
            result = subprocess.run(['curl','--proto','=https','--proto-redir','=https','-fsSL','--retry','2',
                                     '--max-time','120','-o',dest,'-w','%{http_code}',origin+directory+'/'+name],
                                    capture_output=True, text=True)
            if optional and result.returncode == 22 and result.stdout == '404':
                return None
            if result.returncode:
                raise RuntimeError(f'Cannot download {directory}/{name}: {result.stderr.strip()}')
            return dest

        sums = {}
        locations = {}
        channel_dir = f'{args.release_revision}/downloads'
        index = fetch(channel_dir, 'SHA256SUMS', optional=True)
        if index is None:
            # Previously published revisions have their channel under docs.
            channel_dir = f'{args.release_revision}/docs/downloads'
            index = fetch(channel_dir, 'SHA256SUMS')

        def read_index(directory, index):
            for line in index.read_text().splitlines():
                sha, name = line.split()
                if not re.fullmatch(r'SkyBridge-CMS-[a-zA-Z0-9._-]+\.zip', name) or not re.fullmatch('[a-f0-9]{64}', sha):
                    raise ValueError('Invalid distribution checksum entry')
                if name in sums and sums[name] != sha:
                    raise ValueError('Conflicting distribution checksums: ' + name)
                sums[name] = sha
                locations.setdefault(name, directory)
        read_index(channel_dir, index)
        if channel_dir == f'{args.release_revision}/downloads':
            # Pre-move packages are used only to verify an older installed build.
            archive_dir = 'b05cb610871803ca37318af526936ab10644a0cc/docs/downloads'
            read_index(archive_dir, fetch(archive_dir, 'SHA256SUMS'))

        def download(name):
            return fetch(locations[name], name)
        if args.prepare_cleanup:
            if os.geteuid() != 0:
                raise ValueError('Передачу защищенного каталога выполняет учетная запись развертывания root.')
            dirs = folder_deployments(site, locks)
            ready = offer_completed_cleanup(site, dirs, download, sums)
            if (site/'install').exists() and not ready:
                raise ValueError('Передача не выполнена. Проверьте завершение обновления, владельца каталога и соответствие комплекта.')
            print('Доступна очистка из админки.' if ready else 'Комплект для очистки отсутствует.')
            return
        channel = json.loads(fetch(channel_dir, 'channel.json').read_bytes())
        target = channel['build']
        if not isinstance(target,int) or channel['file'] != folder_name(target, channel['version']) or channel['sha256'] != args.bundle_sha:
            raise ValueError('Release channel does not match the requested archive')
        def payload(build, version, label):
            name = folder_name(build, version)
            if name not in sums:
                raise ValueError(f'No verified source distribution for {build}')
            outer = download(name)
            verify(outer, sums[name])
            if build == target:
                verify(outer, args.bundle_sha)
            dest = folder/(label+'.zip')
            with zipfile.ZipFile(outer) as z, z.open('release.zip') as compressed, dest.open('xb') as out:
                shutil.copyfileobj(compressed, out)
            return dest
        args.payload = payload(target,channel['version'],'target')
        args.target_sha = digest(args.payload)
        with zipfile.ZipFile(args.payload) as z:
            if archived_identity(z) != (channel['version'],target):
                raise ValueError('Build identifier differs from the verified release channel')
        dirs = folder_deployments(site, locks)
        current_version, current = installed_identity(site)
        pending = site.parent/('.managed-update-'+site.name)/'pending.json'
        if current is not None and current > target:
            raise ValueError(f'На сайте уже установлена более новая сборка {current}.')
        if pending.exists() or current == target:
            args.original = args.payload
        else:
            args.original = payload(current,current_version if current else None,'source')
        args.original_sha = digest(args.original)
        print(f'Установлено: {current or "схема 38 без номера сборки"}. Цель: {target}.', flush=True)
        if run(args) is False:
            raise ValueError('Прежние файлы восстановлены. Повторите эту команду.')
        if installed_build(site) != target:
            raise ValueError('Unexpected installed build after switching')
        refresh_folder_baselines(dirs,args.payload,args.target_sha,as_owner(site/'data/private/core/site.sqlite3'))
        try:
            offer_completed_cleanup(site, dirs, download, sums)
        except (OSError, ValueError, KeyError, zipfile.BadZipFile, subprocess.CalledProcessError) as error:
            print(f'Автоматическая очистка комплекта недоступна: {error}', file=sys.stderr)
        print(f'Готово. Установлена сборка {target}; схема БД проверена мастером.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--site', type=Path, required=True)
    parser.add_argument('--service')
    parser.add_argument('--php')
    source = parser.add_mutually_exclusive_group(required=True)
    parser.add_argument('--prepare-cleanup', action='store_true', help='With --release-revision, only hand off an already completed installer to the admin panel')
    source.add_argument('--original', type=Path)
    source.add_argument('--release-revision', help='Immutable SkyBridge CMS commit containing a folder channel')
    parser.add_argument('--bundle-sha', help='Expected SHA-256 of the entire folder distribution')
    parser.add_argument('--original-sha')
    parser.add_argument('--target-sha')
    try:
        args = parser.parse_args()
        if args.prepare_cleanup and not args.release_revision:
            parser.error('--prepare-cleanup needs --release-revision')
        if not args.prepare_cleanup and (not args.php or not args.service):
            parser.error('A code update needs --php and --service')
        if args.release_revision:
            update_from_release(args)
        elif args.original_sha and args.target_sha:
            run(args)
        else:
            parser.error('--original needs --original-sha and --target-sha')
    except (OSError, ValueError, RuntimeError, subprocess.SubprocessError, sqlite3.Error) as exc:
        sys.exit(f'Update stopped: {exc}')
