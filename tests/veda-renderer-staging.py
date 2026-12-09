#!/usr/bin/env python3
"""Exercise offline renderer staging and exact-build admission in a disposable tree."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
BUILD = (ROOT / 'VERSION').read_text(encoding='ascii').splitlines()[1]
PHP = shutil.which('php')
if not PHP:
    raise SystemExit('BLOCKED: PHP CLI required')
RENDERER = ROOT / 'modules/veda/renderer.php'
STAGE = ROOT / 'docs/tools/stage-browser-set.php'
SET = 'spatial-renderers'
IMPORT = ROOT / 'docs/tools/import-veda-vendors.py'


def run(args, *, success=True, env=None):
    result = subprocess.run([str(x) for x in args], cwd=ROOT, env=env,
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=300)
    if (result.returncode == 0) != success:
        raise AssertionError((args, result.returncode, result.stdout, result.stderr))
    return result.stdout


def ready(site, admission, wanted):
    env = dict(os.environ)
    env.pop('CMS_VISUALIZER_CANDIDATE', None)
    if admission is not None:
        env['CMS_VISUALIZER_CANDIDATE'] = admission
    value = run([PHP, '-r',
                 'define("BUILD_ID",$argv[1]);require $argv[2];'
                 'echo veda_renderer_ready($argv[3])?"READY":"NOT_READY";',
                 BUILD, RENDERER, site], env=env)
    assert value == (b'READY' if wanted else b'NOT_READY'), (admission, value)


with tempfile.TemporaryDirectory(prefix='cms-veda-renderer-stage-') as name:
    work = Path(name).resolve()
    verified, site = work / 'verified', work / 'site'
    (site/'vendor/spatial-renderers').mkdir(parents=True)
    shutil.copyfile(ROOT / 'VERSION', site / 'VERSION')
    assets = site / 'vendor/spatial-renderers/assets'
    ready(site, BUILD, False)
    run([sys.executable, '-B', IMPORT, '--output', verified])
    # The stager neither needs nor creates a module. Invalid set IDs are refused.
    run([PHP, STAGE, 'unregistered', verified, site, BUILD], success=False)
    assert not (site/'modules').exists() and not assets.exists()
    receipt = verified / 'vendor/echarts/receipt.json'
    saved = receipt.with_name('receipt.saved')
    receipt.rename(saved)
    try:
        run([PHP, STAGE, SET, verified, site, BUILD], success=False)
        assert not assets.exists() and not list(assets.parent.glob('.browser-assets-*'))
    finally:
        saved.rename(receipt)
    wrong = '0' * 11 if BUILD != '0' * 11 else '1' * 11
    run([PHP, STAGE, SET, verified, site, wrong], success=False)
    assert not assets.exists()
    run([PHP, STAGE, SET, verified, site, BUILD])
    assert not (site/'modules').exists()
    doc = json.loads((assets / 'receipt.json').read_bytes())
    assert doc['build'] == BUILD and doc['format'] == 1
    rows = doc['files']
    members = {row['path'] for row in rows}
    assert len(rows) == len(members)
    assert {'cesiumjs/Build/Cesium/Cesium.csp.js',
            'cesiumjs/Build/Cesium/SkyBridgeWorkers.js',
            'threejs/examples/jsm/controls/OrbitControls.js',
            'echarts/dist/echarts.min.js'} <= members
    assert {p.relative_to(assets).as_posix() for p in assets.rglob('*') if p.is_file()} == (
        members | {'receipt.json', '.htaccess'})
    for row in rows:
        path = assets / row['path']
        data = path.read_bytes()
        assert len(data) == row['bytes'] and hashlib.sha256(data).hexdigest() == row['sha256']
    for vendor in ('cesiumjs', 'threejs', 'echarts'):
        assert any(p.split('/')[0] == vendor and p.split('/')[-1] in
                   ('LICENSE', 'LICENSE.md', 'LICENSE.txt') for p in members), vendor
    ready(site, None, False)
    ready(site, wrong, False)
    ready(site, BUILD, True)
    run([PHP, ROOT/'tests/veda-observer-stage.php', '--admitted', site])
    snapshot = (assets / 'receipt.json').read_bytes()
    run([PHP, STAGE, SET, verified, site, BUILD], success=False)
    assert (assets / 'receipt.json').read_bytes() == snapshot
    target = assets / 'echarts/dist/echarts.min.js'
    original = target.read_bytes()
    target.write_bytes(bytes([original[0] ^ 1]) + original[1:])
    ready(site, BUILD, False)
    target.write_bytes(original)
    target.unlink()
    ready(site, BUILD, False)
    target.write_bytes(original)
    ready(site, BUILD, True)
    guard=assets/'.htaccess'
    original_guard=guard.read_bytes()
    guard.write_text('Options +Indexes')
    ready(site, BUILD, False)
    guard.write_bytes(original_guard)
    ready(site, BUILD, True)
print('VEDA_RENDERER_STAGING_AND_ADMISSION=PASS')
