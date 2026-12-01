#!/usr/bin/env python3
"""Build a removable /install/ bundle from the verified source inventory."""
import argparse
import hashlib
import io
import json
from pathlib import Path
import runpy
import re
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[2]
pkg = runpy.run_path(str(ROOT / 'system/cli/package-site.py'))


def pack(entries):
    output = io.BytesIO()
    with zipfile.ZipFile(output, 'w') as archive:
        for name, value in sorted(entries.items()):
            info = zipfile.ZipInfo(name)
            info.external_attr = 0o100644 << 16
            archive.writestr(info, value, compress_type=zipfile.ZIP_DEFLATED)
    return output.getvalue()


def build(destination, development=False):
    pkg['verify_tree'](ROOT)
    records = pkg['manifest_records']((ROOT / pkg['MANIFEST']).read_bytes())
    files = pkg['install_records'](records, enforce_budget=not development)
    runtime = {name: (ROOT / name).read_bytes() for name in files if not name.startswith('install/')}
    payload = pack(runtime)
    prior = {}
    downloads = ROOT / 'docs/downloads'
    version = runtime['VERSION'].decode().strip()
    build_id = runtime['system/build-id.txt'].decode().strip()
    current_folder = f'SkyBridge-CMS-{version}.{build_id}-folder.zip'
    for line in (downloads / 'SHA256SUMS').read_text().splitlines():
        digest, name = line.split()
        if Path(name).name != name or name == current_folder or not name.endswith(('-install.zip','-folder.zip')):
            continue
        data = (downloads / name).read_bytes()
        if hashlib.sha256(data).hexdigest() != digest:
            raise ValueError('Previous distribution checksum differs: ' + name)
        if name.endswith('-folder.zip'):
            with zipfile.ZipFile(io.BytesIO(data)) as previous:
                data = previous.read('release.zip')
        with zipfile.ZipFile(io.BytesIO(data)) as archive:
            for path in pkg['archive_members'](archive):
                if not path.startswith('install/'):
                    prior.setdefault(path, set()).add(hashlib.sha256(archive.read(path)).hexdigest())
    base = int(re.search(rb'const CMS_DB_BASE=(\d+);', runtime['system/core/db-migrations.php'])[1])
    target = int(re.search(rb'const CMS_DB_SCHEMA=(\d+);', runtime['system/core/db.php'])[1])
    meta = json.dumps({'base': base, 'target': target, 'version': runtime['VERSION'].decode().strip(),
                       'zip': hashlib.sha256(payload).hexdigest(),
                       'files': {n: hashlib.sha256(v).hexdigest() for n, v in runtime.items()},
                       'prior': {n: sorted(v) for n, v in prior.items()}},
                      sort_keys=True, separators=(',', ':')).encode()
    launcher = (ROOT / 'install/index.php').read_bytes().replace(
        b'<?php\n', b"<?php\ndefine('SPS_FOLDER_PACKAGE', '" + hashlib.sha256(meta).hexdigest().encode() + b"');\n"
        + f"define('SPS_FOLDER_BASE', {base});\ndefine('SPS_FOLDER_TARGET', {target});\n".encode(), 1)
    bundle = pack({'index.php': launcher, 'folder.php': (ROOT / 'install/folder.php').read_bytes(),
                   'template.php': (ROOT / 'install/template.php').read_bytes(),
                   '.htaccess': (ROOT / 'install/.htaccess').read_bytes(), 'release.json': meta, 'release.zip': payload})
    if not development and len(bundle) > pkg['INSTALL_LIMIT']:
        raise ValueError('Folder package exceeds release budget')
    with tempfile.NamedTemporaryFile(dir=destination.parent, delete=False) as out:
        out.write(bundle)
        tmp = Path(out.name)
    tmp.replace(destination)
    print(hashlib.sha256(bundle).hexdigest(), destination.name)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('destination', type=Path)
    parser.add_argument('--development', action='store_true')
    args = parser.parse_args()
    build(args.destination, args.development)
