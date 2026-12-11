#!/usr/bin/env python3
"""Install each Veda scenario in a fresh copy of the exact clean distribution."""
import argparse
from pathlib import Path
import runpy
import shutil
import subprocess
import sys
import tempfile

sys.dont_write_bytecode = True
ROOT = Path(__file__).resolve().parents[1]
CASES = ('components', 'ru', 'en', 'de', 'fr', 'it', 'be', 'sa')
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--case', choices=CASES, action='append',
                    help='Select diagnostic cases; default is every scenario')
args = parser.parse_args()
php = shutil.which('php')
if not php or subprocess.run([php,'-r','exit(extension_loaded("pdo_sqlite")?0:1);']).returncode:
    raise SystemExit('BLOCKED: PDO SQLite CLI is required for native installation')
package = runpy.run_path(str(ROOT/'system/cli/package-site.py'))
package['verify_tree'](ROOT, check_install=True)
records = package['manifest_records']((ROOT/package['MANIFEST']).read_bytes())
install = package['install_records'](records)
assert not any(package['review_renderer_source'](path) or path.startswith(('modules/veda/assets/','vendor/spatial-renderers/assets/'))
               for path in install)
assert all(path in install for path in ('templates/veda/template.json','modules/veda/module.json',
    'modules/astro-calculations/module.json','modules/astro-calendar/module.json',
    'modules/astro-interpretation/module.json','modules/astro-horary/module.json','modules/astro-jyotish/module.json','modules/astro-natal/module.json','modules/astro-prashna/module.json'))
failed = []
for case in args.case or CASES:
    print('VEDA_INSTALL_MATRIX_CASE='+case, flush=True)
    with tempfile.TemporaryDirectory(prefix='cms-veda-install-') as name:
        site = Path(name).resolve()/'site'
        for path in install:
            target = site/path
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(ROOT/path,target)
        test = site/'tests/veda-install-matrix.php'
        test.parent.mkdir()
        shutil.copyfile(ROOT/'tests/veda-install-matrix.php',test)
        try:
            rc = subprocess.run([php,'-d','error_reporting=-1',str(test),case],
                                cwd=site, timeout=300).returncode
            # The installer and the operator's verification run in distinct
            # PHP processes. Exercise exactly the deployment verifier after
            # every real locale install, not only the in-process assertions.
            if rc == 0 and case != 'components':
                with (ROOT/'docs/tools/check-clean-site.php').open('rb') as verifier:
                    rc = subprocess.run([php,'-d','error_reporting=-1','--',str(site)],
                                        stdin=verifier, cwd=site, timeout=300).returncode
        except subprocess.TimeoutExpired:
            rc = 124
        if rc:
            failed.append((case,rc))
print(f'VEDA_INSTALL_MATRIX cases={len(args.case or CASES)} failures={failed}', flush=True)
raise SystemExit(1 if failed else 0)
