#!/usr/bin/env python3
"""Pure filesystem checks for exact vendor switches; no service or DB writes."""
import hashlib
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
print(f'MANAGED_VENDOR_SWITCH=PASS checks={n}')
