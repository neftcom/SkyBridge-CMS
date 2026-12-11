#!/usr/bin/env python3
"""Offline installation and rollback of a registered vendor or browser set."""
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
import stat
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
LIMIT = 268435456
TREE_LIMIT = 536870912
ID = re.compile(r'[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*')
SHA = re.compile(r'[a-f0-9]{64}')
# Only deployment-reviewed build adapters may prepare browser sets.
BROWSER_LOCKS = {'spatial-renderers': 'docs/veda/vendor-git-lock.json'}


def canonical_dir(path, private=False):
    st = path.lstat()
    if (path.resolve(strict=True) != path or not stat.S_ISDIR(st.st_mode)
            or st.st_uid != os.geteuid() or st.st_mode & (0o077 if private else 0o022)):
        raise ValueError('Unprotected directory: ' + str(path))


def plain_file(path, trusted=False):
    st = path.lstat()
    if path.resolve(strict=True) != path or not stat.S_ISREG(st.st_mode) or st.st_nlink != 1:
        raise ValueError('Not a canonical regular file: ' + str(path))
    if trusted and (st.st_uid != os.geteuid() or st.st_mode & 0o022):
        raise ValueError('Unprotected operator file: ' + str(path))
    return st


def file_hash(path):
    plain_file(path)
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def read_record(path, limit=65536, trusted=True):
    size = plain_file(path, trusted).st_size
    if not 0 < size <= limit:
        raise ValueError('Invalid receipt size')
    with path.open('rb') as stream:
        raw = stream.read(limit + 1)
    if len(raw) != size:
        raise ValueError('Receipt changed')
    value = json.loads(raw)
    if not isinstance(value, dict):
        raise ValueError('Expected receipt object')
    return value


def sync_dir(path):
    fd = os.open(path, os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def tree_hash(root):
    """Fingerprint exact bytes and root/file modes; refuse linked/foreign entries."""
    if not os.path.lexists(root):
        return None
    canonical_dir(root)
    rows, total = [], 0
    def visit(path, name, depth):
        nonlocal total
        if depth > 64 or len(rows) >= 32768:
            raise ValueError('Vendor tree entry budget')
        st = path.lstat()
        if path.resolve(strict=True) != path or st.st_uid != os.geteuid() or st.st_mode & 0o022:
            raise ValueError('Unprotected vendor tree')
        mode = stat.S_IMODE(st.st_mode)
        if stat.S_ISDIR(st.st_mode):
            rows.append([name, 'd', mode, st.st_gid])
            for child in sorted(path.iterdir(), key=lambda p: p.name):
                visit(child, name + '/' + child.name, depth + 1)
        elif stat.S_ISREG(st.st_mode) and st.st_nlink == 1:
            total += st.st_size
            if total > TREE_LIMIT:
                raise ValueError('Vendor tree byte budget')
            rows.append([name, 'f', mode, st.st_gid, st.st_size, file_hash(path)])
        else:
            raise ValueError('Linked or special vendor member')
    visit(root, '', 0)
    return hashlib.sha256(json.dumps(rows, ensure_ascii=True, separators=(',', ':')).encode()).hexdigest()


def protect_stage(root):
    canonical_dir(root)
    for folder, dirs, files in os.walk(root, topdown=False, followlinks=False):
        for name in files:
            path = Path(folder)/name
            plain_file(path, True)
            path.chmod(0o644)
            with path.open('rb') as stream:
                os.fsync(stream.fileno())
        for name in dirs:
            canonical_dir(Path(folder)/name)
        path = Path(folder)
        canonical_dir(path)
        path.chmod(0o755)
        sync_dir(path)


def position(live, staged, job):
    pair = (tree_hash(live), tree_hash(staged))
    before, after = job['before'], job['after']
    if before == after or after is None:
        raise ValueError('Invalid switch identities')
    if pair == (before, after):
        return 'before'
    if pair == (after, before):
        return 'after'
    raise ValueError('Vendor switch has conflicting bytes; keep service offline')


def switch(live, staged, job, wanted, exchange):
    current = position(live, staged, job)
    if current == wanted:
        return
    if wanted not in ('before', 'after'):
        raise ValueError('Invalid switch direction')
    if os.path.lexists(live) and os.path.lexists(staged):
        exchange(live, staged)
    else:
        source, target = (staged, live) if wanted == 'after' else (live, staged)
        if os.path.lexists(target) or not source.is_dir():
            raise ValueError('Vendor move target changed')
        # Both parents are root-owned and the common operator lock is held.
        os.rename(source, target)
        for parent in (source.parent, target.parent):
            sync_dir(parent)
    if position(live, staged, job) != wanted:
        raise ValueError('Vendor switch did not preserve the reviewed tree')


def lock_file(stack, path, trusted=True, create=False):
    flags = os.O_RDWR | os.O_NOFOLLOW
    if create:
        flags |= os.O_CREAT
    if path.parent.resolve(strict=True) != path.parent:
        raise ValueError('Linked lock parent')
    fd = os.open(path, flags, 0o600)
    stream = stack.enter_context(os.fdopen(fd, 'r+b'))
    st = os.fstat(stream.fileno())
    if not stat.S_ISREG(st.st_mode) or st.st_nlink != 1 or (
            trusted and (st.st_uid != os.geteuid() or st.st_mode & 0o022)):
        raise ValueError('Invalid update lock')
    fcntl.flock(stream, fcntl.LOCK_EX | fcntl.LOCK_NB)


def offline(unit):
    result = subprocess.run(
        ['systemctl', 'show', '-p', 'LoadState', '-p', 'ActiveState', '-p', 'SubState', '-p', 'MainPID', '--', unit],
        check=True, stdout=subprocess.PIPE, text=True)
    state = dict(line.split('=', 1) for line in result.stdout.splitlines() if '=' in line)
    if any(state.get(k) != v for k, v in
           {'LoadState':'loaded','ActiveState':'inactive','SubState':'dead','MainPID':'0'}.items()):
        raise ValueError('Stop the dedicated PHP-FPM service before changing a vendor')


def php(args, *values):
    result = subprocess.run([args.php, str(ROOT/'system/cli/vendor-package.php'), *map(str, values)],
                            check=True, stdout=subprocess.PIPE)
    return json.loads(result.stdout)


def browser_mode(args):
    return getattr(args, 'browser_set', None) is not None


def deployment_path(args):
    if not browser_mode(args):
        return Path('vendor')/args.id
    registry = read_record(ROOT/'system/core/vendor-registry.json', 131072, False)
    set_id = args.browser_set
    if set_id != args.id or set_id not in BROWSER_LOCKS or set_id in registry['vendors']:
        raise ValueError('Browser set has no independent reviewed staging adapter')
    spec = registry['browser_sets'].get(set_id)
    if not spec or spec['directory'] != f'vendor/{set_id}/assets':
        raise ValueError('Invalid registered browser destination')
    return Path(spec['directory'])


def browser_source(args):
    lock = ROOT/BROWSER_LOCKS[args.browser_set]
    plain_file(lock, True)
    if file_hash(lock) != args.sha256:
        raise ValueError('Reviewed browser source lock SHA-256 differs')
    return lock


def browser_snapshot(args, site):
    result = subprocess.run([args.php, str(ROOT/'system/cli/vendor-browser-set.php'),
                             'inspect', str(site), args.browser_set],
                            check=True, stdout=subprocess.PIPE)
    return json.loads(result.stdout)


def prepare_browser(args, job, stage):
    # Verify and copy the pinned source set offline. The fixed build adapter
    # derives CSP-safe assets in a private composition tree; no uploaded
    # runtime receipt or executable manifest is trusted.
    browser_source(args)
    relative = deployment_path(args)
    if args.browser_set != 'spatial-renderers':
        raise ValueError('No reviewed browser staging implementation')
    verified = job/'verified-source'
    subprocess.run([sys.executable, '-I', str(ROOT/'docs/tools/import-veda-vendors.py'),
                    '--output', str(verified)], check=True, stdout=sys.stderr)
    (stage/relative.parent).mkdir(parents=True, mode=0o700)
    shutil.copyfile(ROOT/'VERSION', stage/'VERSION')
    build = (ROOT/'VERSION').read_text(encoding='ascii').splitlines()[1]
    subprocess.run([args.php, str(ROOT/'docs/tools/stage-browser-set.php'),
                    args.browser_set, str(verified), str(stage), build], check=True, stdout=sys.stderr)
    package = browser_snapshot(args, stage)
    if package is None or package['status'] != 'ready' or package['build'] != build:
        raise ValueError('Staged browser set did not pass the CMS registry check')
    return package


def checked_site(args):
    site = args.site
    canonical_dir(ROOT)
    if ROOT == site or ROOT.is_relative_to(site):
        raise ValueError('Use an independently reviewed operator checkout outside the live site')
    canonical_dir(site.parent)
    canonical_dir(site)
    canonical_dir(site/'vendor')
    for marker in ('.cms-update-agent', '.cms-update-fence'):
        if os.path.lexists(site/marker):
            raise ValueError('Protected updater authority required for this site')
    for name in ('VERSION', 'system/core/vendor-registry.json', 'vendor/.htaccess',
                 'system/core/vendor-registry.php', 'system/core/vendor-inventory.php',
                 'system/core/vendor-deployed.php', 'system/core/vendor-package.php',
                 'system/core/package-archive.php', 'system/core/package-values.php'):
        plain_file(site/name, True)
        if file_hash(site/name) != file_hash(ROOT/name):
            raise ValueError('Operator checkout differs from the installed site: ' + name)
    reg = read_record(ROOT/'system/core/vendor-registry.json', 131072, False)
    if browser_mode(args):
        relative = deployment_path(args)
        browser_source(args)
        canonical_dir(site/relative.parent.parent)
        canonical_dir(site/relative.parent)
        contracts = ['.htaccess', str(relative.parent/'.htaccess'),
                     'system/cli/vendor-browser-set.php', 'system/core/release-identity.php',
                     'templates/admin/assets/core/visualizer.js', 'templates/admin/assets/core/visualizer-echarts.js',
                     'templates/admin/assets/core/visualizer-runtime.js',
                     'templates/admin/assets/spatial/renderer-adapters.js',
                     'templates/admin/assets/geometry/projections.js',
                     'templates/admin/assets/position/terrain-section.js',
                     'templates/admin/assets/position/terrain-plan.js',
                     'templates/admin/assets/position/terrain-contours.js',
                     'templates/admin/assets/spatial/renderer-cesium.js',
                     'templates/admin/assets/spatial/cesium-widget.js',
                     'templates/admin/assets/spatial/renderer-three.js',
                     'templates/admin/assets/spatial/renderer-strokes.js',
                     'templates/admin/assets/spatial/renderer-echarts.js',
                     'templates/admin/assets/spatial/renderer-shared.js',
                     'templates/admin/assets/spatial/renderer-location.js',
                     'templates/admin/assets/position/earth-basemap.js',
                     'templates/admin/assets/position/earth-places.js',
                     'templates/admin/assets/astrology/zodiac-renderer.js',
                     'templates/admin/assets/astrology/chart-style.json',
                     'templates/admin/assets/astrology/house-renderer.js',
                     'templates/admin/assets/astronomy/solar-display.js',
                     'templates/admin/assets/core/visualizer-cesium-camera.js',
                     'templates/admin/assets/core/visualizer-globe-relief.js',
                     'templates/admin/assets/core/visualizer-three-camera.js',
                     'templates/admin/assets/core/terrain-region-selection.js']
        # A browser set can be deployed before any consumer. When Veda is
        # present, retain the exact consumer contract check; a partial module
        # or leftover template must not silently bypass it.
        consumers = ('modules/veda', 'templates/admin/modules/veda')
        if any(os.path.lexists(site/name) for name in consumers):
            contracts.extend(('modules/veda/module.json', 'modules/veda/renderer.php', 'modules/veda/model.php',
                              'modules/veda/astrology-layer.php', 'modules/veda/zodiac-ring.php', 'modules/veda/house-layer.php',
                              'templates/admin/modules/veda/astrology-layer.js', 'templates/admin/modules/veda/zodiac-renderer.js', 'templates/admin/modules/veda/house-renderer.js',
                              'templates/admin/modules/veda/workspace.php', 'templates/admin/modules/veda/spatial-result.php',
                              'templates/admin/modules/veda/workspace.js', 'templates/admin/modules/veda/local-hud.js', 'templates/admin/modules/veda/local-hud-geometry.js', 'templates/admin/modules/veda/local-hud.css',
                              'templates/admin/modules/veda/renderer-adapters.js',
                              'templates/admin/modules/veda/renderer-shared.js',
                              'templates/admin/modules/veda/renderer-cesium.js',
                              'templates/admin/modules/veda/renderer-three.js',
                              'templates/admin/modules/veda/renderer-echarts.js',
                              'templates/admin/modules/veda/renderer-location.js', 'templates/admin/modules/veda/earth-controls.php', 'templates/admin/modules/veda/earth-info.php', 'templates/admin/modules/veda/earth-basemap.js', 'templates/admin/modules/veda/scene-controls.php', 'templates/admin/modules/veda/scene-controls.js', 'templates/admin/assets/position/earth-land.svg', 'templates/admin/modules/veda/orbit-sphere.js', 'templates/admin/modules/veda/observer-location.js', 'templates/admin/modules/veda/observer-globe.js', 'templates/admin/modules/veda/observation-page.js', 'templates/admin/modules/veda/result-tabs.js', 'templates/admin/modules/veda/analysis-views.js', 'templates/admin/modules/veda/section-overlay.js', 'templates/admin/modules/veda/earth-places.js', 'templates/admin/assets/position/earth-places.json', 'templates/admin/modules/veda/place-search.js', 'templates/admin/modules/veda/place-search.php', 'templates/admin/modules/veda/workspace.css'))
        if (site/'system/core/service-blocks/position/api.php').is_file():
            contracts.append('templates/admin/assets/position/gebco-2025-10m.bin')
        for name in contracts:
            plain_file(site/name, True)
            if file_hash(site/name) != file_hash(ROOT/name):
                raise ValueError('Browser consumer contract differs: ' + name)
        return file_hash(site/'VERSION'), file_hash(site/'system/core/vendor-registry.json')
    spec = reg['vendors'].get(args.id)
    if spec is None:
        raise ValueError('Vendor not registered')
    if spec['kind'] == 'php-tree':
        pin = Path(spec['tree']['pin'])
        if pin.is_absolute() or '..' in pin.parts or not str(pin).startswith('system/core/'):
            raise ValueError('Invalid provider pin')
        plain_file(site/pin, True)
        if file_hash(site/pin) != file_hash(ROOT/pin):
            raise ValueError('Pinned provider contract differs from reviewed checkout')
    return file_hash(site/'VERSION'), file_hash(site/'system/core/vendor-registry.json')


def copy_prepared(args, area, job):
    source = area/args.id/'package.zip'
    receipt = read_record(source.parent/'prepared.json', 16384, False)
    if (receipt.get('id') != args.id or receipt.get('sha256') != args.sha256
            or receipt.get('status') != 'PREPARED_NOT_INSTALLED'
            or type(receipt.get('bytes')) is not int or not 0 < receipt['bytes'] <= LIMIT):
        raise ValueError('Prepared receipt differs from the independently pinned request')
    plain_file(source)
    dest = job/'package.zip'
    count, digest = 0, hashlib.sha256()
    fd = os.open(source, os.O_RDONLY | os.O_NOFOLLOW)
    with os.fdopen(fd, 'rb') as stream, dest.open('xb') as out:
        if not stat.S_ISREG(os.fstat(stream.fileno()).st_mode):
            raise ValueError('Invalid prepared archive')
        while True:
            chunk = stream.read(65536)
            if not chunk:
                break
            count += len(chunk)
            if count > receipt['bytes']:
                raise ValueError('Prepared archive byte count differs')
            digest.update(chunk)
            out.write(chunk)
        out.flush()
        os.fsync(out.fileno())
    if count != receipt['bytes'] or digest.hexdigest() != args.sha256:
        raise ValueError('Prepared archive SHA-256 differs')
    return dest, receipt


def bind_job(args, state, rec, identity):
    if (rec.get('format') != 1 or rec.get('site') != str(args.site)
            or rec.get('unit') != args.service or rec.get('id') != args.id
            or rec.get('sha256') != args.sha256 or rec.get('build') != identity[0]
            or rec.get('registry') != identity[1] or rec.get('action') not in ('install', 'rollback')
            or rec.get('target', 'vendor') != ('browser-set' if browser_mode(args) else 'vendor')
            or not isinstance(rec.get('job'), str)
            or not re.fullmatch('vendor-' + re.escape(args.id) + r'-[a-z0-9_]{8}', rec['job'])
            or not isinstance(rec.get('after'), str) or not SHA.fullmatch(rec['after'])
            or (rec.get('before') is not None and
                (not isinstance(rec['before'], str) or not SHA.fullmatch(rec['before'])))
            or rec['before'] == rec['after']
            or not isinstance(rec.get('package'), dict) or rec['package'].get('id') != args.id
            or 'previous' not in rec):
        raise ValueError('Vendor journal differs from this deployment and request')
    job = state/rec['job']
    canonical_dir(job, private=True)
    canonical_dir(job/'stage', private=True)
    relative = deployment_path(args)
    canonical_dir(job/'stage'/relative.parent, private=True)
    return job, args.site/relative, job/'stage'/relative


def verify_position(args, live, staged, rec):
    side = position(live, staged, rec)
    result = (browser_snapshot(args, args.site) if browser_mode(args)
              else php(args, 'check-installed', args.site, args.id))
    if result != (rec['package'] if side == 'after' else rec['previous']):
        raise ValueError('Live vendor compatibility differs from the journal')
    return side


def finish(args, state, rec, identity, save):
    job, live, staged = bind_job(args, state, rec, identity)
    side = verify_position(args, live, staged, rec)
    completed = side == ('after' if rec['action'] == 'install' else 'before')
    outcome = ('installed' if rec['action'] == 'install' else 'rolled_back') if completed else 'aborted'
    final = dict(rec, outcome=outcome)
    save(job, 'last-' + rec['action'], final)
    if completed:
        save(state, 'vendor-' + args.id, final)
    (state/'vendor-pending.json').unlink()
    sync_dir(state)
    print(json.dumps(final, ensure_ascii=False))
    return outcome


def perform(args, state, rec, identity, worker):
    job, live, staged = bind_job(args, state, rec, identity)
    start = 'before' if rec['action'] == 'install' else 'after'
    if verify_position(args, live, staged, rec) != start:
        raise ValueError('Review no longer matches live vendor')
    worker['save'](state, 'vendor-pending', rec)
    try:
        switch(live, staged, rec, 'after' if start == 'before' else 'before', worker['exchange'])
        verify_position(args, live, staged, rec)
    except BaseException:
        # Only undo the exact pair we recorded, never a conflicting local edit.
        # If even this fails, keep the journal and the stopped service.
        switch(live, staged, rec, start, worker['exchange'])
        finish(args, state, rec, identity, worker['save'])
        raise
    # If publishing the receipt is interrupted, recover inspects the actual
    # pair and completes the corresponding state without repeating the move.
    return finish(args, state, rec, identity, worker['save'])


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['install','recover','rollback'])
    parser.add_argument('--site', type=Path, required=True)
    parser.add_argument('--php', required=True)
    parser.add_argument('--service', required=True)
    selection = parser.add_mutually_exclusive_group(required=True)
    selection.add_argument('--id', help='Registered independent vendor package')
    selection.add_argument('--browser-set', help='Registered browser staging set')
    parser.add_argument('--sha256', required=True, help='Approved archive digest, or exact browser source lock digest')
    parser.add_argument('--writers-paused', action='store_true')
    args = parser.parse_args()
    if browser_mode(args):
        args.id = args.browser_set
    if (os.geteuid() != 0 or not args.writers_paused or not args.site.is_absolute()
            or not Path(args.php).is_absolute() or not ID.fullmatch(args.id)
            or not SHA.fullmatch(args.sha256)
            or not re.fullmatch(r'[A-Za-z0-9_.@-]+\.service', args.service)
            or args.service.startswith('-')):
        parser.error('Root, canonical paths, dedicated service, independent SHA-256 and paused writers required')
    os.umask(0o077)
    identity = checked_site(args)
    offline(args.service)
    state = args.site.parent/('.managed-update-' + args.site.name)
    state.mkdir(mode=0o700, exist_ok=True)
    canonical_dir(state, private=True)
    managed = runpy.run_path(str(ROOT/'docs/tools/managed-code-update.py'))
    worker = runpy.run_path(str(ROOT/'system/cli/site-maintenance.py'))
    with ExitStack() as locks:
        managed['folder_deployments'](args.site, locks)
        lock_file(locks, state/'control.lock', create=True)
        if os.path.lexists(state/'pending.json'):
            raise ValueError('Recover pending core switch first')
        identity = checked_site(args)
        offline(args.service)
        area = args.site/'data/private/vendor-packages'
        if os.path.lexists(area):
            if area.resolve(strict=True) != area or not area.is_dir():
                raise ValueError('Linked vendor preparation area')
            if os.path.lexists(area/'control.lock'):
                lock_file(locks, area/'control.lock', trusted=False)
            elif args.action == 'install' and not browser_mode(args):
                raise ValueError('Prepared vendor lock missing')
        pending = state/'vendor-pending.json'
        if os.path.lexists(pending):
            if args.action != 'recover':
                raise ValueError('Recover pending vendor switch first')
            rec = read_record(pending)
            finish(args, state, rec, identity, worker['save'])
            return
        if args.action == 'recover':
            raise ValueError('No pending vendor switch')
        if args.action == 'rollback':
            rec = read_record(state/('vendor-' + args.id + '.json'))
            if rec.get('outcome') != 'installed':
                raise ValueError('No installed transaction to roll back')
            rec = {k:v for k,v in rec.items() if k != 'outcome'}
            rec['action'] = 'rollback'
        else:
            relative = deployment_path(args)
            live = args.site/relative
            before = tree_hash(live)
            job = Path(tempfile.mkdtemp(prefix='vendor-' + args.id + '-', dir=state))
            stage = job/'stage'
            stage.mkdir(mode=0o700)
            if browser_mode(args):
                previous = browser_snapshot(args, args.site)
                package = prepare_browser(args, job, stage)
            else:
                archive, prepared = copy_prepared(args, area, job)
                plan = php(args, 'stage', archive, args.sha256, stage, args.site)
                if plan.get('prepared') != prepared or plan.get('id') != args.id or plan.get('sha256') != args.sha256:
                    raise ValueError('Prepared package or registry differs from the reviewed copy')
                package = {k:plan[k] for k in ('id','version','upstream_version','kind','status')}
                previous = plan['previous']
            staged = stage/relative
            protect_stage(staged)
            directory = staged.parent
            while directory != job.parent:
                sync_dir(directory)
                directory = directory.parent
            after = tree_hash(staged)
            if tree_hash(live) != before:
                raise ValueError('Live vendor changed after review')
            if before == after:
                if browser_mode(args) and package == previous:
                    print(json.dumps(dict(package, outcome='already-installed')))
                    shutil.rmtree(job)
                    sync_dir(state)
                    return
                raise ValueError('Package is identical')
            rec = dict(format=1, site=str(args.site), unit=args.service, id=args.id,
                       sha256=args.sha256, build=identity[0], registry=identity[1],
                       job=job.name, before=before, after=after, action='install',
                       package=package, previous=previous)
            if browser_mode(args):
                rec['target'] = 'browser-set'
        offline(args.service)
        perform(args, state, rec, identity, worker)


if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print('VENDOR_SWITCH_REFUSED: ' + str(error), file=sys.stderr)
        sys.exit(1)
