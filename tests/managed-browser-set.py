#!/usr/bin/env python3
"""Real offline browser bytes through the shared vendor switch and journal.
No live systemd service, browser admission, database or site is modified.
"""
from argparse import Namespace
import hashlib
import json
import os
from pathlib import Path
import runpy
import shutil
import tempfile

ROOT = Path(__file__).resolve().parents[1]
m = runpy.run_path(str(ROOT/'docs/tools/managed-vendor-install.py'))
worker = runpy.run_path(str(ROOT/'system/cli/site-maintenance.py'))
sha = hashlib.sha256((ROOT/'docs/veda/vendor-git-lock.json').read_bytes()).hexdigest()
BUILD = (ROOT/'VERSION').read_text(encoding='ascii').splitlines()[1]
PHP = shutil.which('php')
if not PHP:
    raise SystemExit('BLOCKED: native PHP required')
n = 0


def check(ok):
    global n
    if not ok:
        raise AssertionError('Managed browser set check ' + str(n+1))
    n += 1


def reject(fn):
    try:
        fn()
    except (ValueError, OSError):
        check(True)
        return
    raise AssertionError('Unsafe browser operation accepted')


mask = os.umask(0o077)
try:
    with tempfile.TemporaryDirectory(prefix='cms-browser-set-') as name:
        root = Path(name).resolve()
        site = root/'site'
        state = root/'state'; state.mkdir(mode=0o700)
        args = Namespace(site=site, php=PHP, service='test.service', id='spatial-renderers',
                         browser_set='spatial-renderers', sha256=sha)
        relative = m['deployment_path'](args)
        check(relative == Path('vendor/spatial-renderers/assets'))
        (site/relative.parent).mkdir(parents=True, mode=0o700)
        shutil.copyfile(ROOT/'VERSION', site/'VERSION')
        live = site/relative
        check(m['browser_snapshot'](args,site) is None)
        reject(lambda: m['browser_source'](Namespace(browser_set=args.browser_set, sha256='0'*64)))
        reject(lambda: m['deployment_path'](Namespace(id='unregistered', browser_set='unregistered')))
        job = Path(tempfile.mkdtemp(prefix='vendor-spatial-renderers-', dir=state))
        stage = job/'stage'; stage.mkdir(mode=0o700)
        package = m['prepare_browser'](args, job, stage)
        staged = stage/relative
        check(package['status']=='ready' and package['build']==BUILD)
        check(set(package['versions'])=={'cesiumjs','threejs','echarts'})
        m['protect_stage'](staged)
        check(not live.exists())
        # Preserve a valid previous build receipt, never relabel it as the
        # new build. Reuse the exact fixed sources to model a retained set.
        shutil.copytree(staged,live)
        receipt_path = live/'receipt.json'
        old = json.loads(receipt_path.read_bytes())
        old['build'] = '20261208022' if BUILD != '20261208022' else '20261208021'
        receipt_path.write_text(json.dumps(old,separators=(',',':')))
        previous = m['browser_snapshot'](args,site)
        check(previous['status']=='receipt-build-mismatch' and previous['versions']==package['versions'])
        identity = ('b'*64,'c'*64)
        rec = dict(format=1, site=str(site), unit=args.service, id=args.id,
                   sha256=args.sha256, build=identity[0], registry=identity[1],
                   job=job.name, before=m['tree_hash'](live), after=m['tree_hash'](staged),
                   action='install', target='browser-set', package=package, previous=previous)
        check(m['perform'](args,state,rec,identity,worker)=='installed')
        check(m['browser_snapshot'](args,site)==package and m['position'](live,staged,rec)=='after')
        check(not (state/'vendor-pending.json').exists())
        # An interrupted rollback after exchange is finalized by the same
        # shared journal code, against the actual byte fingerprints.
        rollback = dict(rec,action='rollback')
        worker['save'](state,'vendor-pending',rollback)
        m['switch'](live,staged,rollback,'before',worker['exchange'])
        check(m['finish'](args,state,rollback,identity,worker['save'])=='rolled_back')
        check(m['browser_snapshot'](args,site)==previous)
        check(not (state/'vendor-pending.json').exists())
        check(m['read_record'](state/'vendor-spatial-renderers.json')['outcome']=='rolled_back')
finally:
    os.umask(mask)
print(f'MANAGED_BROWSER_SET=PASS checks={n}')
