#!/usr/bin/env python3
"""First install of the independently pinned Astronomy PHP tree on a TEST site.

Use the existing managed vendor journal, lock, switch and recovery functions.
A present library is checked, never replaced. No production admission.
"""
import argparse
from contextlib import ExitStack
import hashlib
import json
import os
from pathlib import Path
import runpy
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
PIN = Path('system/core/service-blocks/astronomy/provider-pin.json')
ID = 'astronomy-php'


def require(ok, message):
    if not ok:
        raise ValueError(message)


def install(args):
    m = runpy.run_path(str(ROOT/'docs/tools/managed-vendor-install.py'))
    managed = runpy.run_path(str(ROOT/'docs/tools/managed-code-update.py'))
    worker = runpy.run_path(str(ROOT/'system/cli/site-maintenance.py'))
    args.id = ID
    args.sha256 = hashlib.sha256((ROOT/PIN).read_bytes()).hexdigest()
    pin = json.loads((ROOT/PIN).read_bytes())
    require(pin['qualification'] == 'candidate-not-approved-for-public-release',
            'This operator only installs the reviewed test candidate')
    require(args.source.is_absolute() and args.source.resolve(strict=True) == args.source
            and args.source.is_dir() and not args.source.is_relative_to(args.site),
            'Canonical independent pinned source required')
    identity = m['checked_site'](args)
    m['offline'](args.service)
    state = args.site.parent/('.managed-update-' + args.site.name)
    state.mkdir(mode=0o700, exist_ok=True)
    m['canonical_dir'](state, private=True)
    relative = m['deployment_path'](args)
    live = args.site/relative
    print('ASTRONOMY_PROVIDER_PIN_SHA256=' + args.sha256, flush=True)
    with ExitStack() as locks:
        managed['folder_deployments'](args.site, locks)
        m['lock_file'](locks, state/'control.lock', create=True)
        require(not any(os.path.lexists(state/n) for n in ('pending.json','vendor-pending.json')),
                'Recover pending operation before provider installation')
        area = args.site/'data/private/vendor-packages'
        if os.path.lexists(area):
            require(area.resolve(strict=True)==area and area.is_dir(), 'Unsafe vendor preparation area')
            if os.path.lexists(area/'control.lock'):
                m['lock_file'](locks, area/'control.lock', trusted=False)
        require(identity == m['checked_site'](args), 'Installed identity changed')
        m['offline'](args.service)
        if os.path.lexists(live):
            m['tree_hash'](live)
            previous = m['php'](args, 'check-installed', args.site, ID)
            require(isinstance(previous, dict) and previous.get('upstream_version') == pin['version'],
                    'Existing provider differs from the independent pin')
            print('ASTRONOMY_PROVIDER=already-verified', flush=True)
            return
        job = Path(tempfile.mkdtemp(prefix='vendor-' + ID + '-', dir=state))
        stage = job/'stage'
        staged = stage/relative
        staged.mkdir(parents=True, mode=0o700)
        prepare = runpy.run_path(str(ROOT/'docs/tools/prepare-astro-provider.py'))['stage']
        prepare(args.source, staged/'library')
        m['protect_stage'](staged)
        for directory in (staged.parent, stage, job, state):
            m['sync_dir'](directory)
        require(not os.path.lexists(live), 'Provider appeared during preparation')
        package = {'id':ID, 'version':None, 'upstream_version':pin['version'],
                   'kind':'php-tree', 'status':'PINNED_LEGACY'}
        rec = dict(format=1, site=str(args.site), unit=args.service, id=ID,
                   sha256=args.sha256, build=identity[0], registry=identity[1],
                   job=job.name, before=None, after=m['tree_hash'](staged),
                   action='install', package=package, previous=None)
        m['offline'](args.service)
        require(m['perform'](args, state, rec, identity, worker)=='installed',
                'Pinned provider switch did not commit')
        print('ASTRONOMY_PROVIDER=installed-pinned-test-candidate', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--site', type=Path, required=True)
    parser.add_argument('--php', required=True)
    parser.add_argument('--service', required=True)
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--writers-paused', action='store_true')
    args = parser.parse_args()
    require(os.geteuid()==0 and args.writers_paused, 'Root and paused writers required')
    os.umask(0o077)
    try:
        install(args)
    except Exception as error:
        print('ASTRONOMY_PROVIDER_REFUSED: ' + str(error), file=sys.stderr)
        sys.exit(1)
