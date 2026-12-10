#!/usr/bin/env python3
"""Exercise neutral and themed scenes in a disposable distribution without Veda."""
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

source = Path(sys.argv[1]).resolve(strict=True)
provider = source / 'vendor/astronomy-php/library'
if not provider.is_dir():
    raise SystemExit('Pass the prepared sky qualification tree with its pinned ephemeris provider')
with tempfile.TemporaryDirectory(prefix='cms-independent-scene-') as name:
    site = Path(name)
    shutil.copytree(source / 'system', site / 'system')
    shutil.copytree(provider, site / 'vendor/astronomy-php/library')
    (site / 'modules').mkdir()
    (site / 'tests').mkdir()
    test = site / 'tests/visualizer-frame-layers.php'
    shutil.copyfile(source / 'tests' / test.name, test)
    path = site / 'system/core/service-blocks.json'
    catalogue = json.loads(path.read_bytes())
    for selected, mode in [
        ([], '--zero-blocks'),
        (['geometry', 'position', 'astronomy'], '--physical'),
        (['geometry', 'position', 'astronomy', 'astrology'], '--provider'),
    ]:
        catalogue['selected'] = selected
        path.write_text(json.dumps(catalogue), encoding='utf-8')
        subprocess.run(['php', str(test), mode], cwd=site, check=True)
