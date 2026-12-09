#!/usr/bin/env python3
"""Pure filesystem checks for exact vendor switches; no service or DB writes."""
from argparse import Namespace
import os
from pathlib import Path
import runpy
import tempfile

ROOT = Path(__file__).resolve().parents[1]
m = runpy.run_path(str(ROOT/'docs/tools/managed-vendor-install.py'))
worker = runpy.run_path(str(ROOT/'system/cli/site-maintenance.py'))
stamp, position, switch = (m[k] for k in ('tree_hash','position','switch'))
n = 0

def check(ok):
    global n
    if not ok:
        raise AssertionError('Vendor switch check ' + str(n+1))
    n += 1

def reject(fn):
    try:
        fn()
    except (ValueError, OSError):
        check(True)
        return
    raise AssertionError('Unsafe vendor switch accepted')

with tempfile.TemporaryDirectory() as name:
    root = Path(name)
    live, stage = root/'live', root/'stage'
    stage.mkdir(mode=0o755)
    (stage/'vendor.json').write_text('new')
    (stage/'vendor.json').chmod(0o644)
    after = stamp(stage)
    job = {'before':None,'after':after}
    check(position(live, stage, job) == 'before')
    switch(live, stage, job, 'after', worker['exchange'])
    check(position(live, stage, job) == 'after' and not stage.exists())
    switch(live, stage, job, 'before', worker['exchange'])
    check(position(live, stage, job) == 'before' and not live.exists())
    live.mkdir(mode=0o755)
    (live/'vendor.json').write_text('old')
    (live/'vendor.json').chmod(0o644)
    before = stamp(live)
    job = {'before':before,'after':after}
    switch(live, stage, job, 'after', worker['exchange'])
    check((live/'vendor.json').read_text() == 'new' and (stage/'vendor.json').read_text() == 'old')
    check(position(live, stage, job) == 'after')
    switch(live, stage, job, 'before', worker['exchange'])
    check(position(live, stage, job) == 'before')
    (live/'vendor.json').write_text('local edit')
    reject(lambda: switch(live, stage, job, 'after', worker['exchange']))
    check((live/'vendor.json').read_text() == 'local edit')
    (live/'vendor.json').write_text('old')
    (stage/'foreign').symlink_to(live/'vendor.json')
    reject(lambda: stamp(stage))
    (stage/'foreign').unlink()
    (stage/'vendor.json').chmod(0o666)
    reject(lambda: stamp(stage))
    (stage/'vendor.json').chmod(0o644)
    os.link(stage/'vendor.json',stage/'hardlink')
    reject(lambda: stamp(stage))
    (stage/'hardlink').unlink()
    check(position(live, stage, job) == 'before')
    reject(lambda: position(live, stage, {'before':after,'after':after}))
# Interruptions are distinguished by the exact directory pair, not by
# trusting an "installed" flag. Exercise durable receipts with a local
# compatibility stub; the real PHP package contract has its own ZIP tests.
with tempfile.TemporaryDirectory() as name:
    root = Path(name)
    site = root/'site'
    (site/'vendor').mkdir(parents=True, mode=0o755)
    state = root/'state'; state.mkdir(mode=0o700)
    job = Path(tempfile.mkdtemp(prefix='vendor-phpmailer-', dir=state))
    (job/'stage').mkdir(mode=0o700)
    (job/'stage/vendor').mkdir(mode=0o700)
    staged = job/'stage/vendor/phpmailer'; staged.mkdir(mode=0o755)
    (staged/'vendor.json').write_text('package')
    (staged/'vendor.json').chmod(0o644)
    live = site/'vendor/phpmailer'
    args = Namespace(site=site, service='test.service', id='phpmailer', sha256='a'*64)
    identity = ('b'*64,'c'*64)
    package = {'id':'phpmailer','version':'1.0.0','upstream_version':'1.0.0',
               'kind':'candidate','status':'COMPATIBLE_NOT_ACTIVATED'}
    rec = dict(format=1, site=str(site), unit=args.service, id=args.id,
               sha256=args.sha256, build=identity[0], registry=identity[1],
               job=job.name, before=None, after=stamp(staged), action='install',
               package=package, previous=None)
    def php_fixture(*unused):
        return package if stamp(live) == rec['after'] else None
    m['verify_position'].__globals__['php'] = php_fixture
    finish = m['finish']; save = worker['save']
    pending = state/'vendor-pending.json'
    pointer = state/'vendor-phpmailer.json'
    save(state, 'vendor-pending', rec)
    check(finish(args, state, rec, identity, save) == 'aborted')
    check(not pending.exists() and not pointer.exists())
    save(state, 'vendor-pending', rec)
    switch(live, staged, rec, 'after', worker['exchange'])
    check(finish(args, state, rec, identity, save) == 'installed')
    check(not pending.exists() and m['read_record'](pointer)['outcome'] == 'installed')
    rollback = dict(rec, action='rollback')
    save(state, 'vendor-pending', rollback)
    check(finish(args, state, rollback, identity, save) == 'aborted')
    check(m['read_record'](pointer)['outcome'] == 'installed')
    save(state, 'vendor-pending', rollback)
    reject(lambda: finish(args, state, rollback, ('d'*64, identity[1]), save))
    check(pending.exists())
    (live/'vendor.json').write_text('conflict')
    reject(lambda: finish(args, state, rollback, identity, save))
    check(pending.exists() and (live/'vendor.json').read_text() == 'conflict')
    (live/'vendor.json').write_text('package')
    switch(live, staged, rollback, 'before', worker['exchange'])
    check(finish(args, state, rollback, identity, save) == 'rolled_back')
    check(not pending.exists() and not live.exists() and m['read_record'](pointer)['outcome'] == 'rolled_back')
print(f'MANAGED_VENDOR_SWITCH=PASS checks={n}')
