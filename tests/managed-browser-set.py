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
        common_contract = ('.htaccess', 'vendor/.htaccess', str(relative.parent/'.htaccess'),
                           'system/core/vendor-registry.json', 'system/core/vendor-registry.php',
                           'system/core/vendor-inventory.php', 'system/core/vendor-deployed.php',
                           'system/core/vendor-package.php', 'system/core/package-archive.php',
                           'system/core/package-values.php', 'system/cli/vendor-browser-set.php',
                           'system/core/release-identity.php', 'templates/admin/assets/core/visualizer.js',
                           'templates/admin/assets/core/visualizer-echarts.js',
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
                           'templates/admin/assets/core/terrain-region-selection.js')
        def copy_contract(names):
            for name in names:
                path = site/name
                path.parent.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(ROOT/name, path)
        copy_contract(common_contract)
        checked = m['checked_site'](args)
        check(not (site/'modules').exists() and len(checked)==2)
        camera_path = 'templates/admin/assets/core/visualizer-cesium-camera.js'
        (site/camera_path).write_text('stale adapter')
        reject(lambda: m['checked_site'](args))
        copy_contract([camera_path])
        consumer_contract = ('modules/veda/module.json', 'modules/veda/renderer.php', 'modules/veda/model.php',
                             'modules/veda/astrology-layer.php', 'modules/veda/zodiac-ring.php', 'modules/veda/house-layer.php',
                              'templates/admin/modules/veda/astrology-layer.js', 'templates/admin/modules/veda/zodiac-renderer.js', 'templates/admin/modules/veda/house-renderer.js',
                             'templates/admin/modules/veda/workspace.php', 'templates/admin/modules/veda/spatial-result.php',
                             'templates/admin/modules/veda/workspace.js',
                             'templates/admin/modules/veda/local-hud.js',
                             'templates/admin/modules/veda/local-hud-geometry.js',
                             'templates/admin/modules/veda/local-hud.css',
                             'templates/admin/modules/veda/renderer-adapters.js',
                              'templates/admin/modules/veda/renderer-shared.js',
                              'templates/admin/modules/veda/renderer-cesium.js',
                              'templates/admin/modules/veda/renderer-three.js',
                              'templates/admin/modules/veda/renderer-echarts.js',
                             'templates/admin/modules/veda/renderer-location.js',
                             'templates/admin/modules/veda/earth-controls.php',
                             'templates/admin/modules/veda/earth-info.php', 'templates/admin/modules/veda/earth-basemap.js',
                             'templates/admin/modules/veda/scene-controls.php', 'templates/admin/modules/veda/scene-controls.js',
                             'templates/admin/assets/position/earth-land.svg',
                             'templates/admin/modules/veda/orbit-sphere.js', 'templates/admin/modules/veda/observer-location.js', 'templates/admin/modules/veda/observer-globe.js', 'templates/admin/modules/veda/observation-page.js', 'templates/admin/modules/veda/result-tabs.js', 'templates/admin/modules/veda/analysis-views.js', 'templates/admin/modules/veda/section-overlay.js',
                             'templates/admin/modules/veda/earth-places.js', 'templates/admin/assets/position/earth-places.json',
                             'templates/admin/modules/veda/place-search.js', 'templates/admin/modules/veda/place-search.php',
                             'templates/admin/modules/veda/workspace.css')
        copy_contract(consumer_contract[:1])
        reject(lambda: m['checked_site'](args))
        copy_contract(consumer_contract)
        check(m['checked_site'](args)==checked)
        (site/consumer_contract[-1]).write_text('tampered')
        reject(lambda: m['checked_site'](args))
        copy_contract(consumer_contract)
        shutil.rmtree(site/'modules')
        reject(lambda: m['checked_site'](args))
        shutil.rmtree(site/'templates/admin/modules')
        check(m['checked_site'](args)==checked)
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
        check(not (stage/'modules').exists())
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
